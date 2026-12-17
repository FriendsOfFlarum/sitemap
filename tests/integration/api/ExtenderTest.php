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

namespace FoF\Sitemap\Tests\integration\api;

use Carbon\Carbon;
use Flarum\Discussion\Discussion;
use Flarum\Post\Post;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use FoF\Sitemap\Extend\Sitemap;
use FoF\Sitemap\Generate\Generator;
use FoF\Sitemap\Resources\Resource;
use FoF\Sitemap\Resources\StaticUrls;
use FoF\Sitemap\Sitemap\Url;
use FoF\Sitemap\Tests\integration\ExcludeDiscussionQueryModifier;
use FoF\Sitemap\Tests\integration\InstanceCountingUrlExpander;
use FoF\Sitemap\Tests\integration\PrefixedDiscussionUrlExpander;
use FoF\Sitemap\Tests\integration\TestDiscussionResource;
use FoF\Sitemap\Tests\integration\TestResource;
use FoF\Sitemap\Tests\integration\XmlSitemapTestTrait;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use UnexpectedValueException;

class ExtenderTest extends TestCase
{
    use XmlSitemapTestTrait;

    public function setUp(): void
    {
        parent::setUp();

        InstanceCountingUrlExpander::$instances = 0;
        InstanceCountingUrlExpander::$calls = [];

        $this->extension('fof-sitemap');

        $this->prepareDatabase([
            Discussion::class => [
                [
                    'id'             => 1,
                    'title'          => 'Test Discussion',
                    'slug'           => 'test-discussion',
                    'created_at'     => Carbon::createFromDate(2023, 1, 1)->toDateTimeString(),
                    'last_posted_at' => Carbon::createFromDate(2023, 1, 1)->toDateTimeString(),
                    'user_id'        => 1,
                    'first_post_id'  => 1,
                    'comment_count'  => 1,
                    'is_private'     => 0,
                ],
                [
                    'id'             => 2,
                    'title'          => 'Second Discussion',
                    'slug'           => 'second-discussion',
                    'created_at'     => Carbon::createFromDate(2023, 1, 2)->toDateTimeString(),
                    'last_posted_at' => Carbon::createFromDate(2023, 1, 2)->toDateTimeString(),
                    'user_id'        => 1,
                    'first_post_id'  => 2,
                    'comment_count'  => 1,
                    'is_private'     => 0,
                ],
                [
                    'id'             => 3,
                    'title'          => 'Third Discussion',
                    'slug'           => 'third-discussion',
                    'created_at'     => Carbon::createFromDate(2023, 1, 3)->toDateTimeString(),
                    'last_posted_at' => Carbon::createFromDate(2023, 1, 3)->toDateTimeString(),
                    'user_id'        => 1,
                    'first_post_id'  => 3,
                    'comment_count'  => 1,
                    'is_private'     => 0,
                ],
            ],
            Post::class => [
                ['id' => 1, 'discussion_id' => 1, 'created_at' => Carbon::createFromDate(2023, 1, 1)->toDateTimeString(), 'user_id' => 1, 'type' => 'comment', 'content' => '<t><p>Test content</p></t>'],
                ['id' => 2, 'discussion_id' => 2, 'created_at' => Carbon::createFromDate(2023, 1, 2)->toDateTimeString(), 'user_id' => 1, 'type' => 'comment', 'content' => '<t><p>Test content</p></t>'],
                ['id' => 3, 'discussion_id' => 3, 'created_at' => Carbon::createFromDate(2023, 1, 3)->toDateTimeString(), 'user_id' => 1, 'type' => 'comment', 'content' => '<t><p>Test content</p></t>'],
            ],
            User::class => [
                ['id' => 2, 'username' => 'testuser', 'email' => 'test@example.com', 'joined_at' => Carbon::createFromDate(
                    2023,
                    1,
                    1
                )->toDateTimeString(), 'comment_count' => 10],
            ],
        ]);
    }

    #[Test]
    public function unified_extender_can_remove_existing_resource()
    {
        $this->extend(
            (new Sitemap())
                ->removeResource(\FoF\Sitemap\Resources\Discussion::class)
        );

        $indexResponse = $this->send($this->request('GET', '/sitemap.xml'));
        $sitemapUrls = $this->getSitemapUrls($indexResponse->getBody()->getContents());

        $foundUserUrl = false;
        $foundDiscussionUrl = false;

        foreach ($sitemapUrls as $sitemapUrl) {
            $sitemapPath = parse_url($sitemapUrl, PHP_URL_PATH);
            $sitemapResponse = $this->send($this->request('GET', $sitemapPath));

            if ($sitemapResponse->getStatusCode() !== 200) {
                continue;
            }

            $sitemapBody = $sitemapResponse->getBody()->getContents();
            $urls = $this->getUrlsFromSitemap($sitemapBody);

            if (count($urls) > 0) {
                $this->assertValidSitemapXml($sitemapBody);

                foreach ($urls as $url) {
                    if (preg_match('/\/u\/\w+/', $url)) {
                        $foundUserUrl = true;
                    }
                    if (preg_match('/\/d\/\d+/', $url)) {
                        $foundDiscussionUrl = true;
                    }
                }
            }
        }

        $this->assertTrue($foundUserUrl, 'Unified extender should still include user URLs when Discussion resource is removed');
        $this->assertFalse($foundDiscussionUrl, 'Unified extender should not include discussion URLs when Discussion resource is removed');
    }

    #[Test]
    public function unified_extender_can_add_custom_resource()
    {
        $this->extend(
            (new Sitemap())
                ->addResource(TestResource::class)
        );

        $indexResponse = $this->send($this->request('GET', '/sitemap.xml'));
        $indexBody = $indexResponse->getBody()->getContents();

        $this->assertNotEmpty($indexBody, 'Sitemap index should not be empty');

        $sitemapUrls = $this->getSitemapUrls($indexBody);

        $foundCustomUrl = false;
        $foundDiscussionUrl = false;

        foreach ($sitemapUrls as $sitemapUrl) {
            $sitemapPath = parse_url($sitemapUrl, PHP_URL_PATH);
            $sitemapResponse = $this->send($this->request('GET', $sitemapPath));

            if ($sitemapResponse->getStatusCode() !== 200) {
                continue;
            }

            $sitemapBody = $sitemapResponse->getBody()->getContents();

            if (empty($sitemapBody)) {
                continue;
            }

            $urls = $this->getUrlsFromSitemap($sitemapBody);

            if (count($urls) > 0) {
                $this->assertValidSitemapXml($sitemapBody);

                foreach ($urls as $url) {
                    if (strpos($url, '/test-resource/user-') !== false) {
                        $foundCustomUrl = true;
                    }
                    if (preg_match('/\/d\/\d+/', $url)) {
                        $foundDiscussionUrl = true;
                    }
                }
            }
        }

        $this->assertTrue($foundCustomUrl, 'Unified extender should include custom resource URLs');
        $this->assertTrue($foundDiscussionUrl, 'Unified extender should still include existing resources when adding custom resource');
    }

    #[Test]
    public function unified_extender_validates_resource_inheritance()
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('has to extend');

        (new Sitemap())->addResource(\stdClass::class);
    }

    #[Test]
    public function unified_extender_can_replace_existing_resource()
    {
        $this->extend(
            (new Sitemap())
                ->replaceResource(\FoF\Sitemap\Resources\Discussion::class, TestDiscussionResource::class)
        );

        $indexResponse = $this->send($this->request('GET', '/sitemap.xml'));
        $indexBody = $indexResponse->getBody()->getContents();

        $this->assertNotEmpty($indexBody, 'Sitemap index should not be empty');

        $sitemapUrls = $this->getSitemapUrls($indexBody);

        $foundCustomDiscussionUrl = false;
        $foundOriginalDiscussionUrl = false;
        $foundUserUrl = false;

        foreach ($sitemapUrls as $sitemapUrl) {
            $sitemapPath = parse_url($sitemapUrl, PHP_URL_PATH);
            $sitemapResponse = $this->send($this->request('GET', $sitemapPath));

            if ($sitemapResponse->getStatusCode() !== 200) {
                continue;
            }

            $sitemapBody = $sitemapResponse->getBody()->getContents();

            if (empty($sitemapBody)) {
                continue;
            }

            $urls = $this->getUrlsFromSitemap($sitemapBody);

            if (count($urls) > 0) {
                $this->assertValidSitemapXml($sitemapBody);

                foreach ($urls as $url) {
                    // Check for custom discussion URL pattern
                    if (strpos($url, '/custom-discussion/') !== false) {
                        $foundCustomDiscussionUrl = true;
                    }
                    // Check for original discussion URL pattern
                    if (preg_match('/\/d\/\d+/', $url)) {
                        $foundOriginalDiscussionUrl = true;
                    }
                    // Check for user URLs (should still be present)
                    if (preg_match('/\/u\/\w+/', $url)) {
                        $foundUserUrl = true;
                    }
                }
            }
        }

        $this->assertTrue($foundCustomDiscussionUrl, 'Unified extender should include custom discussion URLs from replacement resource');
        $this->assertFalse($foundOriginalDiscussionUrl, 'Unified extender should not include original discussion URLs when Discussion resource is replaced');
        $this->assertTrue($foundUserUrl, 'Unified extender should still include other resources when Discussion resource is replaced');
    }

    #[Test]
    public function unified_extender_can_add_static_url()
    {
        // First register a custom route that we can reference
        $this->extend(
            (new \Flarum\Extend\Routes('forum'))
                ->get('/test-static-page', 'test.static.route', function () {
                    return new \Laminas\Diactoros\Response\HtmlResponse('<h1>Test Static Page</h1>');
                }),
            (new Sitemap())
                ->addStaticUrl('test.static.route')
        );

        $indexResponse = $this->send($this->request('GET', '/sitemap.xml'));
        $indexBody = $indexResponse->getBody()->getContents();

        $this->assertNotEmpty($indexBody, 'Sitemap index should not be empty');

        $sitemapUrls = $this->getSitemapUrls($indexBody);

        $foundStaticUrl = false;
        $foundDiscussionUrl = false;

        foreach ($sitemapUrls as $sitemapUrl) {
            $sitemapPath = parse_url($sitemapUrl, PHP_URL_PATH);
            $sitemapResponse = $this->send($this->request('GET', $sitemapPath));

            if ($sitemapResponse->getStatusCode() !== 200) {
                continue;
            }

            $sitemapBody = $sitemapResponse->getBody()->getContents();

            if (empty($sitemapBody)) {
                continue;
            }

            $urls = $this->getUrlsFromSitemap($sitemapBody);

            if (count($urls) > 0) {
                $this->assertValidSitemapXml($sitemapBody);

                foreach ($urls as $url) {
                    // Look for our custom static route URL
                    if (strpos($url, '/test-static-page') !== false) {
                        $foundStaticUrl = true;
                    }
                    if (preg_match('/\/d\/\d+/', $url)) {
                        $foundDiscussionUrl = true;
                    }
                }
            }
        }

        $this->assertTrue($foundStaticUrl, 'Unified extender should include static URL from registered route');
        $this->assertTrue($foundDiscussionUrl, 'Unified extender should still include existing resources when adding static URLs');
    }

    #[Test]
    public function modify_resource_query_closure_filters_discussions()
    {
        $this->extend(
            (new Sitemap())
                ->modifyResourceQuery(\FoF\Sitemap\Resources\Discussion::class, fn (Builder $query) => $query->where('discussions.id', '!=', 2))
        );

        $this->assertEquals([1, 3], $this->getIdsFromUrls($this->getAllSitemapUrls(), '/d/'));
    }

    #[Test]
    public function modify_resource_query_modifiers_from_separate_extenders_stack()
    {
        $this->extend(
            (new Sitemap())
                ->modifyResourceQuery(\FoF\Sitemap\Resources\Discussion::class, function (Builder $query) {
                    $query->where('discussions.id', '!=', 2);
                }),
            (new Sitemap())
                ->modifyResourceQuery(\FoF\Sitemap\Resources\Discussion::class, fn (Builder $query) => $query->where('discussions.id', '!=', 3))
        );

        $this->assertEquals([1], $this->getIdsFromUrls($this->getAllSitemapUrls(), '/d/'));
    }

    public static function modifierRegisteredBeforeReplace(): array
    {
        return [
            'modifier registered before replace' => [true],
            'modifier registered after replace'  => [false],
        ];
    }

    #[Test]
    #[DataProvider('modifierRegisteredBeforeReplace')]
    public function modify_resource_query_applies_to_replacement_subclass(bool $modifierFirst)
    {
        $modifier = (new Sitemap())
            ->modifyResourceQuery(\FoF\Sitemap\Resources\Discussion::class, fn (Builder $query) => $query->where('discussions.id', '!=', 2));
        $replacement = (new Sitemap())
            ->replaceResource(\FoF\Sitemap\Resources\Discussion::class, TestDiscussionResource::class);

        $this->extend(...($modifierFirst ? [$modifier, $replacement] : [$replacement, $modifier]));

        $urls = $this->getAllSitemapUrls();

        $this->assertEquals([1, 3], $this->getIdsFromUrls($urls, '/custom-discussion/'));
        $this->assertEquals([], $this->getIdsFromUrls($urls, '/d/'), 'The replaced Discussion resource should not be in the sitemap');
    }

    #[Test]
    public function modify_resource_query_resolves_invokable_class_from_container()
    {
        $this->setting('fof-sitemap-test.excluded_discussion_id', '3');

        $this->extend(
            (new Sitemap())
                ->modifyResourceQuery(\FoF\Sitemap\Resources\Discussion::class, ExcludeDiscussionQueryModifier::class)
        );

        $this->assertEquals([1, 2], $this->getIdsFromUrls($this->getAllSitemapUrls(), '/d/'));
    }

    #[Test]
    public function modify_resource_query_can_replace_static_urls_collection()
    {
        $this->extend(
            (new \Flarum\Extend\Routes('forum'))
                ->get('/test-static-page', 'test.static.route', function () {
                    return new \Laminas\Diactoros\Response\HtmlResponse('<h1>Test Static Page</h1>');
                }),
            (new Sitemap())
                ->addStaticUrl('test.static.route')
                ->modifyResourceQuery(StaticUrls::class, fn (Collection $routes) => $routes->reject(fn (string $route) => $route === 'test.static.route'))
        );

        $urls = $this->getAllSitemapUrls();

        $this->assertEmpty(array_filter($urls, fn (string $url) => str_contains($url, '/test-static-page')), 'Filtered static route should not be in the sitemap');
        $this->assertEquals([1, 2, 3], $this->getIdsFromUrls($urls, '/d/'));
    }

    #[Test]
    public function modify_resource_query_returning_empty_collection_skips_resource()
    {
        $this->extend(
            (new Sitemap())
                ->modifyResourceQuery(StaticUrls::class, fn (Collection $routes) => collect())
        );

        $urls = $this->getAllSitemapUrls();

        $this->assertNotEmpty($urls);
        $this->assertEquals([1, 2, 3], $this->getIdsFromUrls($urls, '/d/'));
    }

    #[Test]
    public function modify_resource_query_leaves_other_resources_untouched()
    {
        $this->extend(
            (new Sitemap())
                ->modifyResourceQuery(\FoF\Sitemap\Resources\User::class, fn (Builder $query) => $query->whereRaw('1 = 0'))
        );

        $urls = $this->getAllSitemapUrls();

        $this->assertEmpty(array_filter($urls, fn (string $url) => preg_match('/\/u\/\w+/', $url)), 'User URLs should be filtered out');
        $this->assertEquals([1, 2, 3], $this->getIdsFromUrls($urls, '/d/'));
    }

    #[Test]
    public function modify_resource_query_validates_resource_inheritance()
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('has to extend');

        (new Sitemap())->modifyResourceQuery(\stdClass::class, fn ($query) => $query);
    }

    #[Test]
    public function modify_resource_query_rejects_invalid_return_value()
    {
        $this->extend(
            (new Sitemap())
                ->modifyResourceQuery(\FoF\Sitemap\Resources\Discussion::class, fn (Builder $query) => true)
        );

        $response = $this->send($this->request('GET', '/sitemap.xml'));

        $this->assertEquals(500, $response->getStatusCode());
    }

    #[Test]
    public function expand_urls_null_keeps_the_url_and_an_empty_iterable_removes_it()
    {
        $calls = [];
        $this->extend(
            (new Sitemap())
                ->expandUrls(function (Url $url, Resource $resource, mixed $item) use (&$calls) {
                    $calls[] = [$url->location, get_class($resource), $item instanceof Discussion ? $item->id : $item];

                    return $item instanceof Discussion && $item->id === 2 ? [] : null;
                })
        );

        $urls = $this->getAllSitemapUrls();

        $this->assertEquals([1, 3], $this->getIdsFromUrls($urls, '/d/'));
        $this->assertContains('http://localhost/u/testuser', $urls);
        $this->assertContains(['http://localhost/d/1-test-discussion', \FoF\Sitemap\Resources\Discussion::class, 1], $calls);
        $this->assertContains(['http://localhost/', StaticUrls::class, 'default'], $calls);
    }

    #[Test]
    public function expand_urls_resolves_an_invokable_class_and_replaces_each_url()
    {
        $this->setting('fof-sitemap-test.url_prefixes', 'a,b');

        $this->extend(
            (new Sitemap())
                ->expandUrls(PrefixedDiscussionUrlExpander::class)
        );

        $urls = $this->getAllSitemapUrls();

        $this->assertEquals([1, 2, 3], $this->getIdsFromUrls($urls, '/a/d/'));
        $this->assertEquals([1, 2, 3], $this->getIdsFromUrls($urls, '/b/d/'));
        $this->assertEquals([], $this->getIdsFromUrls($urls, 'localhost/d/'));
        $this->assertSame('http://localhost/b/d/1-test-discussion', $urls[array_search('http://localhost/a/d/1-test-discussion', $urls) + 1]);

        $alternates = '<xhtml:link rel="alternate" hreflang="a" href="http://localhost/a/d/1-test-discussion"/>'
            .'<xhtml:link rel="alternate" hreflang="b" href="http://localhost/b/d/1-test-discussion"/></url>';
        $this->assertSame(2, substr_count(implode('', $this->getAllSitemapSetBodies()), $alternates));
    }

    #[Test]
    public function expand_urls_uses_one_class_instance_per_build()
    {
        $this->extend(
            (new Sitemap())
                ->expandUrls(InstanceCountingUrlExpander::class)
        );

        $generator = $this->app()->getContainer()->make(Generator::class);

        $generator->loop();
        $firstBuildCalls = InstanceCountingUrlExpander::$calls;
        InstanceCountingUrlExpander::$calls = [];
        $generator->loop();
        $secondBuildCalls = InstanceCountingUrlExpander::$calls;

        $this->assertGreaterThan(1, count($firstBuildCalls));
        $this->assertSame([1], array_values(array_unique($firstBuildCalls)));
        $this->assertSame(count($firstBuildCalls), count($secondBuildCalls));
        $this->assertSame([2], array_values(array_unique($secondBuildCalls)));
    }

    #[Test]
    public function expand_urls_from_separate_extenders_chain_in_registration_order()
    {
        $appendSuffixes = fn (string ...$suffixes) => function (Url $url, Resource $resource, mixed $item) use ($suffixes) {
            if (!$item instanceof Discussion) {
                yield $url;

                return;
            }

            foreach ($suffixes as $suffix) {
                yield $url->withLocation($url->location.$suffix);
            }
        };

        $this->extend(
            (new Sitemap())->expandUrls($appendSuffixes('/a1', '/a2')),
            (new Sitemap())->expandUrls($appendSuffixes('/b1', '/b2'))
        );

        $urls = $this->getAllSitemapUrls();

        $this->assertEquals([
            'http://localhost/d/1-test-discussion/a1/b1',
            'http://localhost/d/1-test-discussion/a1/b2',
            'http://localhost/d/1-test-discussion/a2/b1',
            'http://localhost/d/1-test-discussion/a2/b2',
        ], array_values(array_filter($urls, fn (string $url) => str_contains($url, '/d/1-'))));
        $this->assertContains('http://localhost/', $urls);
    }

    public static function invalidExpanderResults(): array
    {
        return [
            'a string'                        => ['not urls', 'string'],
            'an iterable containing a string' => [['http://localhost/x'], 'iterable containing string'],
        ];
    }

    #[Test]
    #[DataProvider('invalidExpanderResults')]
    public function expand_urls_rejects_invalid_return_value(mixed $result, string $type)
    {
        $this->extend(
            (new Sitemap())
                ->expandUrls(fn (Url $url, Resource $resource, mixed $item) => $result)
        );

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('must return null or an iterable of '.Url::class.', got '.$type);

        $this->app()->getContainer()->make(Generator::class)->loop();
    }

    #[Test]
    public function expand_urls_rejects_a_class_that_is_not_invokable()
    {
        $this->extend((new Sitemap())->expandUrls(\stdClass::class));

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('must be callable, got stdClass');

        $this->app()->getContainer()->make(Generator::class)->loop();
    }

    /**
     * Return the sorted, unique numeric IDs that follow $pathPrefix in the given URLs.
     */
    private function getIdsFromUrls(array $urls, string $pathPrefix): array
    {
        $ids = [];

        foreach ($urls as $url) {
            if (preg_match('#'.preg_quote($pathPrefix, '#').'(\d+)#', $url, $matches)) {
                $ids[] = (int) $matches[1];
            }
        }

        $ids = array_values(array_unique($ids));
        sort($ids);

        return $ids;
    }
}
