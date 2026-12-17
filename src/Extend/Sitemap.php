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

namespace FoF\Sitemap\Extend;

use Flarum\Extend\ExtenderInterface;
use Flarum\Extension\Extension;
use Flarum\Foundation\ContainerUtil;
use FoF\Sitemap\Resources\Resource;
use FoF\Sitemap\Resources\StaticUrls;
use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

class Sitemap implements ExtenderInterface
{
    private array $resourcesToAdd = [];
    private array $resourcesToRemove = [];
    private array $resourcesToReplace = [];
    private array $queryModifiers = [];
    private array $urlExpanders = [];
    private array $staticUrls = [];
    private bool $forceCached = false;

    /**
     * Add a resource to the sitemap. Specify the ::class of the resource.
     * Resource must extend FoF\Sitemap\Resources\Resource.
     *
     * @param string $resource
     *
     * @return self
     */
    public function addResource(string $resource): self
    {
        $this->validateResource($resource);
        $this->resourcesToAdd[] = $resource;

        return $this;
    }

    /**
     * Remove a resource from the sitemap. Specify the ::class of the resource.
     *
     * @param string $resource
     *
     * @return self
     */
    public function removeResource(string $resource): self
    {
        $this->resourcesToRemove[] = $resource;

        return $this;
    }

    /**
     * Replace an existing resource with a new one. Specify the ::class of both resources.
     * Both resources must extend FoF\Sitemap\Resources\Resource.
     *
     * @param string $oldResource The resource to replace
     * @param string $newResource The replacement resource
     *
     * @return self
     */
    public function replaceResource(string $oldResource, string $newResource): self
    {
        $this->validateResource($newResource);
        $this->resourcesToReplace[$oldResource] = $newResource;

        return $this;
    }

    /**
     * Modify the query of a resource before the sitemap is built.
     * Applies to the given resource class and all of its subclasses, including replacements registered
     * via replaceResource() that extend it. Modifiers from all extensions stack and run in registration order.
     *
     * The modifier receives the result of Resource::query() (a Builder, or a Collection for StaticUrls) and the
     * resource instance. A Builder can be modified in place; any non-null return value replaces the query.
     * The modifier can be a callable or the ::class of an invokable class, which is resolved from the container.
     *
     * @param class-string<resource> $resourceClass
     * @param callable|class-string  $modifier
     *
     * @return self
     */
    public function modifyResourceQuery(string $resourceClass, callable|string $modifier): self
    {
        $this->validateResource($resourceClass);
        $this->queryModifiers[] = [$resourceClass, $modifier];

        return $this;
    }

    /**
     * Expand or replace each URL of the sitemap, for example to list one URL per language with hreflang alternates.
     * Applies to the URLs of all resources. Expanders from all extensions stack and run in registration order:
     * each URL returned by one expander is passed to the next.
     *
     * The expander receives the FoF\Sitemap\Sitemap\Url built for an item, the resource instance and the item
     * itself (a model, or a Collection item such as a route name for StaticUrls). Returning null keeps the URL
     * unchanged; returning an iterable of FoF\Sitemap\Sitemap\Url replaces the URL with those URLs, so an empty
     * iterable removes it from the sitemap.
     * The expander can be a callable or the ::class of an invokable class, which is resolved from the container
     * once per generator, so one instance serves all URLs of a build.
     *
     * @param callable|class-string $expander
     *
     * @return self
     */
    public function expandUrls(callable|string $expander): self
    {
        $this->urlExpanders[] = $expander;

        return $this;
    }

    /**
     * Add a static URL to the sitemap. Specify the route name.
     *
     * @param string $routeName
     *
     * @return self
     */
    public function addStaticUrl(string $routeName): self
    {
        $this->staticUrls[] = $routeName;

        return $this;
    }

    /**
     * Force cached mode, disabling runtime mode and any other modes.
     * Intended for use in managed hosting.
     *
     * @return self
     */
    public function forceCached(): self
    {
        $this->forceCached = true;

        return $this;
    }

    public function extend(Container $container, ?Extension $extension = null): void
    {
        if (!empty($this->resourcesToAdd) || !empty($this->resourcesToRemove) || !empty($this->resourcesToReplace)) {
            $container->extend('fof-sitemaps.resources', function (array $resources) {
                // Replace existing resources
                if (!empty($this->resourcesToReplace)) {
                    foreach ($this->resourcesToReplace as $oldResource => $newResource) {
                        $key = array_search($oldResource, $resources);
                        if ($key !== false) {
                            $resources[$key] = $newResource;
                        }
                    }
                }

                // Add new resources
                foreach ($this->resourcesToAdd as $resource) {
                    $resources[] = $resource;
                }

                // Remove specified resources
                if (!empty($this->resourcesToRemove)) {
                    $resources = array_filter($resources, function ($res) {
                        return !in_array($res, $this->resourcesToRemove);
                    });
                }

                return array_values($resources); // Re-index array
            });
        }

        if (!empty($this->queryModifiers)) {
            $container->extend('fof-sitemaps.queryModifiers', function (array $modifiers) use ($container) {
                foreach ($this->queryModifiers as [$resourceClass, $modifier]) {
                    $modifiers[] = [$resourceClass, ContainerUtil::wrapCallback($modifier, $container)];
                }

                return $modifiers;
            });
        }

        if (!empty($this->urlExpanders)) {
            $container->extend('fof-sitemaps.urlExpanders', function (array $expanders) use ($container) {
                // Resolved here, once per generator: ContainerUtil::wrapCallback() would build the class for every URL.
                foreach ($this->urlExpanders as $expander) {
                    $expanders[] = is_string($expander) && !is_callable($expander) ? $container->make($expander) : $expander;
                }

                return $expanders;
            });
        }

        // Register static URLs
        foreach ($this->staticUrls as $routeName) {
            StaticUrls::addRoute($routeName);
        }

        // Force cached mode if requested
        if ($this->forceCached) {
            $container->instance('fof-sitemaps.forceCached', true);
        }
    }

    private function validateResource(string $resource): void
    {
        foreach (class_parents($resource) as $class) {
            if ($class === Resource::class) {
                return;
            }
        }

        throw new InvalidArgumentException("{$resource} has to extend ".Resource::class);
    }
}
