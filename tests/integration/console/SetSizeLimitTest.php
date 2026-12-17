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

namespace FoF\Sitemap\Tests\integration\console;

use Carbon\Carbon;
use Flarum\Discussion\Discussion;
use Flarum\Post\Post;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\Testing\integration\ConsoleTestCase;
use Flarum\User\User;
use FoF\Sitemap\Deploy\DeployInterface;
use FoF\Sitemap\Exceptions\SetSizeLimitReachedException;
use FoF\Sitemap\Extend\Sitemap;
use FoF\Sitemap\Generate\Generator;
use FoF\Sitemap\Sitemap\Url;
use FoF\Sitemap\Sitemap\UrlSet;
use FoF\Sitemap\Tests\integration\PrefixedDiscussionUrlExpander;
use FoF\Sitemap\Tests\integration\XmlSitemapTestTrait;
use Illuminate\Contracts\Container\Container;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class SetSizeLimitTest extends ConsoleTestCase
{
    use XmlSitemapTestTrait;

    public const SIZE_LIMIT = 1500;

    private const DISCUSSIONS = 6;

    private static ?int $oversizeDiscussion = null;

    private static ?string $oversizePrefix = null;

    public function setUp(): void
    {
        parent::setUp();

        self::$oversizeDiscussion = null;
        self::$oversizePrefix = null;

        $this->extension('fof-sitemap');

        $discussions = [];
        $posts = [];
        for ($id = 1; $id <= self::DISCUSSIONS; $id++) {
            $date = Carbon::createFromDate(2023, 1, $id)->toDateTimeString();
            $discussions[] = ['id' => $id, 'title' => "Discussion $id", 'slug' => "discussion-$id", 'created_at' => $date, 'last_posted_at' => $date, 'user_id' => 1, 'first_post_id' => $id, 'comment_count' => 1, 'is_private' => 0];
            $posts[] = ['id' => $id, 'discussion_id' => $id, 'created_at' => $date, 'user_id' => 1, 'type' => 'comment', 'content' => '<t><p>Test content</p></t>'];
        }

        $this->prepareDatabase([
            Discussion::class => $discussions,
            Post::class       => $posts,
            User::class       => [
                ['id' => 2, 'username' => 'testuser', 'email' => 'test@example.com', 'joined_at' => Carbon::createFromDate(2023, 1, 1)->toDateTimeString(), 'comment_count' => 10],
            ],
        ]);

        $this->setting('fof-sitemap-test.url_prefixes', 'a,b,c');
        $this->extend(
            (new Sitemap())
                ->expandUrls(PrefixedDiscussionUrlExpander::class)
        );
    }

    #[Test]
    public function cached_build_splits_sets_before_they_exceed_the_size_limit()
    {
        $this->setting('fof-sitemap.mode', 'multi-file');
        $this->useSizeLimitedSets();

        $output = $this->runCommand(['command' => 'fof:sitemap:build']);
        $this->assertStringContainsString('Completed', $output);

        $this->assertSetsWithinLimitWithAllUrlsInOrder($this->getAllSitemapSetBodies());
    }

    #[Test]
    public function runtime_sitemap_splits_sets_before_they_exceed_the_size_limit()
    {
        $this->setting('fof-sitemap.mode', 'run');
        $this->useSizeLimitedSets();

        $this->assertSetsWithinLimitWithAllUrlsInOrder($this->getAllSitemapSetBodies());
    }

    public static function oversizeDiscussions(): array
    {
        return [
            'first item of a fresh set'     => [1, 'a'],
            'after stored URLs'             => [2, 'a'],
            'after URLs in the current set' => [2, 'b'],
        ];
    }

    #[Test]
    #[DataProvider('oversizeDiscussions')]
    public function url_that_alone_exceeds_the_size_limit_fails_the_build_and_leaves_the_published_sets_intact(int $discussionId, string $prefix)
    {
        $this->setting('fof-sitemap.mode', 'multi-file');
        $this->extend(
            (new Sitemap())
                ->expandUrls(function (Url $url, $resource, mixed $item) {
                    return $item instanceof Discussion && $item->id === self::$oversizeDiscussion && str_contains($url->location, '/'.self::$oversizePrefix.'/d/')
                        ? [$url->withLocation($url->location.'/'.str_repeat('a', self::SIZE_LIMIT))]
                        : null;
                })
        );
        $this->useSizeLimitedSets();

        $this->runCommand(['command' => 'fof:sitemap:build']);
        $storedBodies = $this->getAllSitemapSetBodies();

        self::$oversizeDiscussion = $discussionId;
        self::$oversizePrefix = $prefix;

        try {
            $this->app()->getContainer()->make(Generator::class)->generate();
            $this->fail('Expected '.SetSizeLimitReachedException::class);
        } catch (SetSizeLimitReachedException $e) {
            $this->assertStringContainsString('does not fit in a set of '.self::SIZE_LIMIT.' bytes', $e->getMessage());
        }

        $this->assertSame($storedBodies, $this->getAllSitemapSetBodies());
    }

    private function useSizeLimitedSets(): void
    {
        $this->app()->getContainer()->singleton(Generator::class, fn (Container $container) => new class($container->make(DeployInterface::class), $container->make('fof-sitemaps.resources'), $container->make(SettingsRepositoryInterface::class), $container->make('fof-sitemaps.queryModifiers'), $container->make('fof-sitemaps.urlExpanders')) extends Generator {
            protected function newUrlSet(): UrlSet
            {
                return new class() extends UrlSet {
                    public const SIZE_LIMIT = SetSizeLimitTest::SIZE_LIMIT;
                };
            }
        });
    }

    private function assertSetsWithinLimitWithAllUrlsInOrder(array $bodies): void
    {
        $urls = [];
        $setsWithDiscussions = [];
        foreach ($bodies as $i => $body) {
            $this->assertLessThanOrEqual(self::SIZE_LIMIT, strlen($body), "Set $i exceeds the size limit");

            $this->assertValidSitemapXml($body);

            $setUrls = $this->getUrlsFromSitemap($body);
            if (array_filter($setUrls, fn (string $url) => str_contains($url, '/d/'))) {
                $setsWithDiscussions[] = $i;
            }

            $urls = array_merge($urls, $setUrls);
        }

        $this->assertGreaterThan(1, count($setsWithDiscussions), 'The discussion URLs should be split over several sets');

        $expectedDiscussionUrls = [];
        for ($id = 1; $id <= self::DISCUSSIONS; $id++) {
            foreach (['a', 'b', 'c'] as $prefix) {
                $expectedDiscussionUrls[] = "http://localhost/$prefix/d/$id-discussion-$id";
            }
        }

        $this->assertSame($expectedDiscussionUrls, array_values(array_filter($urls, fn (string $url) => str_contains($url, '/d/'))));
        $this->assertSame(array_values(array_unique($urls)), $urls, 'No URL should be listed twice');
        $this->assertContains('http://localhost/u/testuser', $urls);
    }
}
