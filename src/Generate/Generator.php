<?php

/*
 * This file is part of fof/sitemap.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 *  For the full copyright and license information, please view the LICENSE
 *  file that was distributed with this source code.
 *
 */

namespace FoF\Sitemap\Generate;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Flarum\Settings\SettingsRepositoryInterface;
use FoF\Sitemap\Deploy\DeployInterface;
use FoF\Sitemap\Deploy\Memory;
use FoF\Sitemap\Deploy\PrunesSets;
use FoF\Sitemap\Deploy\StoredSet;
use FoF\Sitemap\Exceptions\SetLimitReachedException;
use FoF\Sitemap\Resources\Resource as AbstractResource;
use FoF\Sitemap\Sitemap\Sitemap;
use FoF\Sitemap\Sitemap\Url;
use FoF\Sitemap\Sitemap\UrlSet;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\Console\Output\OutputInterface;
use UnexpectedValueException;

class Generator
{
    protected const BUILD_LEASE_SECONDS = 600;

    protected ?\Closure $refreshBuildLease = null;
    protected float $leaseRefreshedAt = 0;
    protected bool $skipped = false;

    public function __construct(
        protected DeployInterface $deploy,
        protected array $resources,
        protected SettingsRepositoryInterface $settings,
        protected array $queryModifiers = [],
        protected array $urlExpanders = []
    ) {
    }

    public function generate(?OutputInterface $output = null): ?string
    {
        $this->skipped = false;

        if (!$this->deploy instanceof \FoF\Sitemap\Deploy\Disk && !$this->deploy instanceof \FoF\Sitemap\Deploy\ProxyDisk) {
            return $this->generateUnlocked($output);
        }

        $store = resolve('cache.store')->getStore();
        $lock = $store instanceof \Illuminate\Contracts\Cache\LockProvider
            ? $store->lock('fof-sitemap.build', static::BUILD_LEASE_SECONDS)
            : null;

        // Without renewable locks builds can't be serialised. Build anyway, as
        // before: a missing sitemap is worse than an unlikely overlap.
        if (!$lock instanceof \Illuminate\Cache\Lock) {
            resolve(\Psr\Log\LoggerInterface::class)->warning('[FoF Sitemap] The cache store has no renewable locks; building without protection against concurrent builds');

            return $this->generateUnlocked($output);
        }

        if (!$lock->get()) {
            $this->skipped = true;
            resolve(\Psr\Log\LoggerInterface::class)->info('[FoF Sitemap] Skipping build: another build is running');
            $output?->writeln(sprintf(
                'Build skipped: another build is running. If a build was killed, its lock expires after at most %d minutes.',
                static::BUILD_LEASE_SECONDS / 60
            ));

            return null;
        }

        try {
            $this->refreshBuildLease = \Closure::fromCallable([$lock, 'refresh']);
            $this->renewBuildLease(true);

            return $this->generateUnlocked($output);
        } finally {
            $this->refreshBuildLease = null;
            $lock->release();
        }
    }

    /**
     * Whether the last generate() call built nothing because another build holds the lock.
     */
    public function wasSkipped(): bool
    {
        return $this->skipped;
    }

    protected function generateUnlocked(?OutputInterface $output = null): ?string
    {
        $logger = resolve(\Psr\Log\LoggerInterface::class);
        $logger->debug('[FoF Sitemap] Generator.generate() started, deploy class: '.get_class($this->deploy));
        $logger->debug('[FoF Sitemap] Generator resources count: '.count($this->resources));

        if (!$output) {
            $output = new NullOutput();
        }

        $startTime = Carbon::now();

        $now = Carbon::now();

        $sets = $this->loop($output);
        $index = (new Sitemap($sets, $now))->toXML();
        $this->renewBuildLease(true);
        $url = $this->deploy->storeIndex($index);

        // Record publication even if a later cleanup fails. Runtime mode (Memory)
        // generates on every request and persists nothing, so there is no build
        // to record, and recording one would write a setting per request.
        if (!$this->deploy instanceof Memory) {
            $this->settings->set('fof-sitemap.last_build_time', time());
        }

        // Publish first: the old index may still reference the surplus sets.
        $this->renewBuildLease(true);
        if ($this->deploy instanceof PrunesSets) {
            $this->deploy->removeStaleSets(count($sets));
        }

        $output->writeln('Completed in '.$startTime->diffForHumans(null, CarbonInterface::DIFF_ABSOLUTE, true, 2));

        return $url;
    }

    /**
     * @param OutputInterface|null $output Parameter is null for backward-compatibility. Might be removed in future version
     *
     * @return StoredSet[]
     */
    public function loop(?OutputInterface $output = null): array
    {
        if (!$output) {
            $output = new NullOutput();
        }

        $urlExpanders = array_map(function ($expander) {
            if (is_string($expander) && !is_callable($expander)) {
                $expander = resolve($expander);
            }

            if (!is_callable($expander)) {
                throw new UnexpectedValueException('A sitemap URL expander must be callable, got '.get_debug_type($expander));
            }

            return $expander;
        }, $this->urlExpanders);

        $set = $this->newUrlSet();
        $remotes = [];
        $i = 0;

        foreach ($this->resources as $res) {
            /** @var AbstractResource $resource */
            $resource = resolve($res);

            if (!$resource->enabled()) {
                $output->writeln("Skipping resource $res");

                continue;
            }

            // Get query once and reuse
            $query = $this->modifyQuery($resource, $resource->query());

            // For Collections, check if empty immediately to avoid unnecessary processing
            if ($query instanceof Collection && $query->isEmpty()) {
                $output->writeln("Skipping resource $res (no results)");
                continue;
            }

            $output->writeln("Processing resource $res");

            // Track if we found any results (for Builder queries where we can't check upfront)
            $foundResults = false;

            $this->each($query, function (mixed $item) use (&$output, &$set, $resource, &$remotes, &$i, &$foundResults, $urlExpanders) {
                $this->renewBuildLease();
                $foundResults = true;
                $url = new Url(
                    $resource->url($item),
                    $resource->lastModifiedAt($item),
                    $resource->dynamicFrequency($item) ?? $resource->frequency(),
                    $resource->dynamicPriority($item) ?? $resource->priority(),
                    $resource->alternatives($item)
                );

                foreach ($this->expandUrl($url, $resource, $item, $urlExpanders) as $expandedUrl) {
                    $this->addToSet($expandedUrl, $set, $remotes, $i, $output);
                }
            }, $this->chunkSize());

            // Log if no results were found during iteration
            if (!$foundResults) {
                $output->writeln("Note: Resource $res yielded no results during processing");
            }

            // Only store the set if it contains URLs (avoid empty sets)
            if (count($set->urls) > 0) {
                $remotes[$i] = $this->storeSet($i, $set);

                $memoryMB = round(memory_get_usage(true) / 1024 / 1024, 2);
                $output->writeln("Storing set $i (Memory: {$memoryMB}MB)");

                // Explicitly clear the URLs array to free memory
                $set->urls = [];

                $i++;

                $set = $this->newUrlSet();
            }
        }

        return $remotes;
    }

    /**
     * @param array<int, StoredSet|null> $remotes
     */
    protected function addToSet(Url $url, UrlSet &$set, array &$remotes, int &$i, OutputInterface $output): void
    {
        try {
            $set->add($url);
        } catch (SetLimitReachedException) {
            $freshSet = $this->newUrlSet();
            $freshSet->add($url);

            $remotes[$i] = $this->storeSet($i, $set);

            $memoryMB = round(memory_get_usage(true) / 1024 / 1024, 2);
            $output->writeln("Storing set $i (Memory: {$memoryMB}MB)");

            // Explicitly clear the URLs array to free memory before creating new set
            $set->urls = [];

            // Force garbage collection after storing large sets
            if ($i % 5 == 0) {
                gc_collect_cycles();
            }

            $i++;

            $set = $freshSet;
        }
    }

    protected function newUrlSet(): UrlSet
    {
        return new UrlSet();
    }

    /**
     * @param callable[] $urlExpanders
     *
     * @return Url[]
     */
    protected function expandUrl(Url $url, AbstractResource $resource, mixed $item, array $urlExpanders): array
    {
        $urls = [$url];

        foreach ($urlExpanders as $expander) {
            $expanded = [];

            foreach ($urls as $current) {
                $result = $expander($current, $resource, $item);

                if ($result === null) {
                    $expanded[] = $current;

                    continue;
                }

                if (!is_iterable($result)) {
                    throw new UnexpectedValueException('A sitemap URL expander must return null or an iterable of '.Url::class.', got '.get_debug_type($result).' (for a URL of '.get_class($resource).')');
                }

                foreach ($result as $expandedUrl) {
                    if (!$expandedUrl instanceof Url) {
                        throw new UnexpectedValueException('A sitemap URL expander must return null or an iterable of '.Url::class.', got iterable containing '.get_debug_type($expandedUrl).' (for a URL of '.get_class($resource).')');
                    }

                    $expanded[] = $expandedUrl;
                }
            }

            $urls = $expanded;
        }

        return $urls;
    }

    protected function each(Builder|Collection $query, callable $callback, int $chunkSize): void
    {
        if ($query instanceof Collection) {
            $query->each($callback);

            return;
        }

        // Apply global scopes once so their ordering/projection is checked too.
        $scoped = $query->applyScopes()->withoutGlobalScopes();
        $base = $scoped->getQuery();
        $model = $scoped->getModel();
        $keyColumns = ['*', $model->getTable().'.*', $model->getKeyName(), $model->getQualifiedKeyName()];
        $columns = $base->columns ?? ['*'];
        $hasKey = count(array_intersect($keyColumns, array_filter($columns, 'is_string'))) > 0;
        $plainProjection = true;
        foreach ($columns as $column) {
            if (!is_string($column) || !preg_match('/^(?:[a-zA-Z_][a-zA-Z0-9_]*\.)?(?:[a-zA-Z_][a-zA-Z0-9_]*|\*)$/D', $column)) {
                $plainProjection = false;
                break;
            }
        }

        // Aggregates, joins, unions and custom ordering need their original semantics.
        if (!$hasKey || !$plainProjection || $base->orders || $base->offset || $base->limit || $base->groups
            || $base->havings || $base->distinct || $base->unions || $base->joins) {
            $query->each($callback, $chunkSize);

            return;
        }

        // The cursor must constrain the whole predicate, including top-level ORs.
        $predicate = $base->forNestedWhere();
        $predicate->wheres = $base->wheres;
        $predicate->setBindings($base->getRawBindings()['where'], 'where');
        $base->wheres = [];
        $base->setBindings([], 'where');
        $base->addNestedWhereQuery($predicate);

        $scoped->eachById($callback, $chunkSize, $model->getQualifiedKeyName(), $model->getKeyName());
    }

    /**
     * A whole chunk of models is held in memory, next to the URL set being filled. Larger chunks are not
     * noticeably faster, and smaller ones cost more on the offset queries that each() falls back to.
     */
    protected function chunkSize(): int
    {
        return 5000;
    }

    protected function renewBuildLease(bool $force = false): void
    {
        if ($this->refreshBuildLease === null || (!$force && microtime(true) - $this->leaseRefreshedAt < 60)) {
            return;
        }
        if (!($this->refreshBuildLease)(static::BUILD_LEASE_SECONDS)) {
            throw new \RuntimeException('Sitemap build lease was lost');
        }
        $this->leaseRefreshedAt = microtime(true);
    }

    protected function storeSet(int $index, UrlSet $set): ?StoredSet
    {
        $xml = $set->toXml();
        $this->renewBuildLease(true);

        return $this->deploy->storeSet($index, $xml);
    }

    protected function modifyQuery(AbstractResource $resource, Builder|Collection $query): Builder|Collection
    {
        foreach ($this->queryModifiers as [$resourceClass, $modifier]) {
            if (!$resource instanceof $resourceClass) {
                continue;
            }

            $result = $modifier($query, $resource);

            if ($result === null) {
                continue;
            }

            if (!$result instanceof Builder && !$result instanceof Collection) {
                throw new UnexpectedValueException('Sitemap query modifier for '.$resourceClass.' must return null, '.Builder::class.' or '.Collection::class.', got '.get_debug_type($result));
            }

            $query = $result;
        }

        return $query;
    }
}
