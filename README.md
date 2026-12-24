# SEO & Sitemap by FriendsOfFlarum
[![MIT license](https://img.shields.io/badge/license-MIT-blue.svg)](https://github.com/FriendsOfFlarum/sitemap/blob/master/LICENSE.md) [![Latest Stable Version](https://img.shields.io/packagist/v/fof/sitemap.svg)](https://packagist.org/packages/fof/sitemap) [![Total Downloads](https://img.shields.io/packagist/dt/fof/sitemap.svg)](https://packagist.org/packages/fof/sitemap) [![OpenCollective](https://img.shields.io/badge/opencollective-fof-blue.svg)](https://opencollective.com/fof/donate)

A comprehensive SEO solution for Flarum that provides both XML sitemaps and robots.txt generation to help search engines discover and index your forum content effectively.

## Features

- **XML Sitemaps**: Automatically generated sitemaps with intelligent content discovery
- **Robots.txt Generation**: Standards-compliant robots.txt with dynamic path detection
- **Search Engine Compliance**: Ensures proper indexing while protecting sensitive areas
- **Extensible Architecture**: Other extensions can easily customize both sitemaps and robots.txt
- **Performance Optimized**: Multiple generation modes for forums of all sizes
- **Smart Integration**: Automatically detects and includes content from popular extensions

The extension intelligently includes content like Discussions, Users, Tags (flarum/tags), and Pages (fof/pages) while providing extensive customization options for developers.

## Installation

This extension requires PHP 8.0 or greater.

Install manually with composer:

```bash
composer require fof/sitemap
```

## Updating

```bash
composer update fof/sitemap
php flarum migrate
php flarum cache:clear
```

## XML Sitemap Generation

The extension automatically generates XML sitemaps at `/sitemap.xml` that help search engines discover and index your forum content.

### Generation Modes

There are two modes available, both serving content from your main domain for search engine compliance.

#### Runtime Mode

The sitemap is generated on-the-fly when requested. Individual sitemap files are served at `/sitemap-1.xml`, `/sitemap-2.xml`, etc.

**Best for**: Small to medium forums with less than **10,000 total items** (discussions, users, tags, pages combined). Most shared hosting environments.

#### Cached Multi-File Mode

Sitemaps are pre-generated and updated via the Flarum scheduler. Content is stored on your configured storage (local disk, S3, CDN) but always served from your main domain.

**Best for**: Larger forums starting at 10,000+ items.

**Manual rebuild**:
```bash
php flarum fof:sitemap:build
```

#### Performance Optimizations

For enterprise customers with millions of items, the "Enable risky performance improvements" option reduces database response size by limiting returned columns. Only enable if generation takes over an hour or saturates your database connection.

### Search Engine Compliance

The extension ensures full search engine compliance:

- **Domain Consistency**: All sitemaps served from your main forum domain
- **Unified URLs**: Consistent structure (`/sitemap.xml`, `/sitemap-1.xml`) regardless of storage
- **Automatic Proxying**: External storage content proxied through your domain
- **Google Search Console Compatible**: Works seamlessly with all major search engines
- **Size Limits**: A new sitemap file starts before one would exceed 50,000 URLs or 50 MB uncompressed

### Scheduling

Cached sitemaps automatically update via the Flarum scheduler. Configure the frequency in extension settings.

Learn more about [Flarum scheduler setup](https://discuss.flarum.org/d/24118).

## Robots.txt Generation

The extension automatically generates a standards-compliant `robots.txt` file at `/robots.txt` that works seamlessly with your sitemap configuration. It replaces any existing robots.txt functionality from other extensions like `v17development/flarum-seo`.

### Features

- **Dynamic Path Detection**: Automatically detects admin, API, and forum paths from your Flarum configuration
- **Settings Integration**: Respects your sitemap exclusion settings (excludeUsers, excludeTags)
- **Extensible System**: Other extensions can easily add, remove, or modify robots.txt entries
- **Standards Compliant**: Generates proper robots.txt format with user-agent grouping
- **Automatic Sitemap References**: Includes your sitemap URL automatically

### Default Behavior

The generated robots.txt includes:

```
User-agent: *
Disallow: /admin
Disallow: /admin/
Disallow: /api
Disallow: /api/
Disallow: /settings
Disallow: /notifications
Disallow: /logout
Disallow: /reset
Disallow: /confirm

Sitemap: https://yourforum.com/sitemap.xml
```

**Conditional entries** (only included when relevant):
- **User profiles** (`/u/`) - Disallowed when `excludeUsers` setting is enabled
- **Tag pages** (`/t/` and `/tags`) - Disallowed when `excludeTags` setting is enabled and flarum/tags extension is installed

### Integration with Sitemap Settings

The robots.txt generation automatically respects your sitemap configuration:

- When **"Leave user profiles out"** is enabled, user profile pages (`/u/`) are disallowed
- When **"Leave tag pages out"** is enabled, tag pages (`/t/`, `/tags`) are disallowed
- The sitemap URL is automatically included based on your forum's URL configuration

This ensures consistency between what's in your sitemap and what's allowed in robots.txt.

## Extending the Extension

This extension provides comprehensive APIs for customizing both XML sitemaps and robots.txt generation.

### Extending XML Sitemaps

#### Using the Unified Sitemap Extender (Recommended)

The recommended way to extend sitemaps uses the unified `Sitemap` extender with method chaining:

```php
use FoF\Sitemap\Extend;
use Illuminate\Database\Eloquent\Builder;

return [
    (new Extend\Sitemap())
        ->addResource(YourCustomResource::class)
        ->removeResource(\FoF\Sitemap\Resources\Tag::class)
        ->replaceResource(\FoF\Sitemap\Resources\User::class, YourCustomUserResource::class)
        ->modifyResourceQuery(\FoF\Sitemap\Resources\Discussion::class, fn (Builder $query) => $query->where('discussions.is_sticky', false))
        ->addStaticUrl('reviews.index')
        ->forceCached(),
];
```

**Available Methods:**
- **`addResource(string $resourceClass)`**: Add a custom resource to the sitemap
- **`removeResource(string $resourceClass)`**: Remove an existing resource from the sitemap
- **`replaceResource(string $oldResourceClass, string $newResourceClass)`**: Replace an existing resource
- **`modifyResourceQuery(string $resourceClass, callable|string $modifier)`**: Filter or adjust the query of an existing resource (see below)
- **`expandUrls(callable|string $expander)`**: Replace or remove the URLs generated for each item (see below)
- **`addStaticUrl(string $routeName)`**: Add a static URL by route name
- **`forceCached()`**: Force cached mode for managed hosting environments

#### Filtering Existing Resources

To leave items out of a built-in resource, use `modifyResourceQuery()` rather than `replaceResource()`. Modifiers from all extensions stack: every registered modifier runs, in registration order. `replaceResource()` swaps the class by exact name, so when two extensions replace or remove the same resource, only one of them takes effect.

```php
use FoF\Sitemap\Extend;
use FoF\Sitemap\Resources;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

return [
    (new Extend\Sitemap())
        // Modify the Builder in place...
        ->modifyResourceQuery(Resources\Discussion::class, function (Builder $query) {
            $query->whereNull('discussions.redirect_url');
        })
        // ...or pass the ::class of an invokable class, resolved from the container
        ->modifyResourceQuery(Resources\Tag::class, ExcludeInternalTags::class)
        // Collection resources such as StaticUrls are filtered by returning a new Collection
        ->modifyResourceQuery(Resources\StaticUrls::class, fn (Collection $routes) => $routes->reject(fn ($route) => $route === 'tags')),
];
```

The modifier receives the resource's query (an Eloquent `Builder`, or a `Collection` for `StaticUrls`) and the resource instance. If it returns `null`, the query it was given is used. Any other return value replaces the query and must be a `Builder` or a `Collection`.

Things to keep in mind:
- A modifier applies to the resource class you name **and to its subclasses**, including a `replaceResource()` replacement that extends it. It does not apply to a replacement that extends `Resource` directly.
- Qualify column names (`discussions.id`, not `id`). When **Risky Performance Improvements** is enabled, the Discussion query selects only `id`, `slug`, `created_at` and `last_posted_at`, and the User query only `id`, `username`, `last_seen_at` and `joined_at`. Adding `where` clauses is fine, but don't rely on other columns being loaded, and avoid joins, which make the unqualified `id` in that select ambiguous.

#### Expanding URLs

`expandUrls()` registers a callable or invokable `::class` that receives the `Url`, the resource and the item. Return `null` to keep the URL, an iterable of `Url` to replace it (see `Url::withLocation()` / `withAlternatives()`), or an empty iterable to remove it. A generator expander keeps a URL by yielding it: `return null` inside a generator yields nothing and removes the URL. Expanders from all extensions chain in registration order, in runtime and cached mode. With Risky Performance Improvements, discussion and user items have only the columns listed above. In runtime mode, expanded URLs count towards the 10,000-item guidance.

#### Creating Custom Resources

Create a class that extends `FoF\Sitemap\Resources\Resource`:

```php
use FoF\Sitemap\Resources\Resource;
use FoF\Sitemap\Sitemap\Frequency;

class YourCustomResource extends Resource
{
    public function query(): Builder
    {
        return YourModel::query()->where('is_public', true);
    }

    public function url($model): string
    {
        return $this->generateRouteUrl('your.route', ['id' => $model->id]);
    }

    public function priority(): float
    {
        return 0.7;
    }

    public function frequency(): string
    {
        return Frequency::WEEKLY;
    }

    public function lastModifiedAt($model): Carbon
    {
        return $model->updated_at ?? $model->created_at;
    }
    
    // Optional: Dynamic values based on model data
    public function dynamicFrequency($model): ?string
    {
        $daysSinceActivity = $model->updated_at->diffInDays(now());
        
        if ($daysSinceActivity < 1) return Frequency::HOURLY;
        if ($daysSinceActivity < 7) return Frequency::DAILY;
        return Frequency::WEEKLY;
    }
}
```

### Extending Robots.txt

#### Using the Robots Extender

Extensions can customize robots.txt using the `Robots` extender:

```php
use FoF\Sitemap\Extend\Robots;

return [
    (new Robots())
        ->addEntry(MyCustomRobotsEntry::class)
        ->removeEntry(\FoF\Sitemap\Robots\Entries\ApiEntry::class)
        ->replace(\FoF\Sitemap\Robots\Entries\AdminEntry::class, MyCustomAdminEntry::class),
];
```

**Available Methods:**
- **`addEntry(string $entryClass)`**: Add a custom robots.txt entry
- **`removeEntry(string $entryClass)`**: Remove an existing entry
- **`replace(string $oldEntryClass, string $newEntryClass)`**: Replace an existing entry

#### Creating Custom Robots Entries

Create a class that extends `FoF\Sitemap\Robots\RobotsEntry`:

```php
use FoF\Sitemap\Robots\RobotsEntry;

class MyCustomRobotsEntry extends RobotsEntry
{
    public function getRules(): array
    {
        return [
            // Use helper methods for clean, readable code
            $this->disallowForAll('/private'),
            $this->crawlDelayFor('Googlebot', 10),
            $this->allowFor('Googlebot', '/special-for-google'),
            $this->disallowFor('BadBot', '/'),
            $this->sitemap('https://example.com/news-sitemap.xml'),
        ];
    }
    
    public function enabled(): bool
    {
        return static::$settings->get('my-extension.enable-robots', true);
    }
}
```

**Helper Methods Available:**
- `disallowForAll(string $path)`, `disallowFor(string $userAgent, string $path)`
- `allowForAll(string $path)`, `allowFor(string $userAgent, string $path)`
- `crawlDelayForAll(int $seconds)`, `crawlDelayFor(string $userAgent, int $seconds)`
- `sitemap(string $url)`

#### Extending Default Entries

All default entries can be extended to modify their behavior:

```php
class CustomAdminEntry extends \FoF\Sitemap\Robots\Entries\AdminEntry
{
    protected function buildAdminRules(string $adminPath): array
    {
        return [
            $this->disallowForAll($adminPath),
            $this->disallowForAll(rtrim($adminPath, '/') . '/'),
            // Allow Googlebot to access public admin stats
            $this->allowFor('Googlebot', $adminPath . '/public-stats'),
        ];
    }
}
```

### Legacy Extenders (Deprecated)

The following extenders are deprecated and will be removed in Flarum 2.0:

```php
// Deprecated - use unified Sitemap extender instead
new \FoF\Sitemap\Extend\RegisterResource(YourResource::class);
new \FoF\Sitemap\Extend\RemoveResource(\FoF\Sitemap\Resources\Tag::class);
new \FoF\Sitemap\Extend\RegisterStaticUrl('reviews.index');
new \FoF\Sitemap\Extend\ForceCached();
```

## Configuration Options

The settings page has three tabs: **What's listed**, **How it's built** and **Advanced**. Fields that don't apply are hidden: a minimum while its pages are left out, and the rebuild frequency in runtime mode. Admin search finds every setting.

Requires Flarum 2.1 or later.

### Changing the settings page from another extension

The settings are registered with Flarum's admin registry, so another extension can replace, move or remove them by key with `new Extend.Admin('fof-sitemap')` (`replaceSetting`, `setSettingPriority`, `removeSetting`), or add its own to these sections: `profiles` and `tags` (What's listed), `build` (How it's built), `hints` and `performance` (Advanced). Besides each setting's own key, the rebuild button is `fof-sitemap.rebuild`. List `fof/sitemap` in your extension's `optional-dependencies` (or require it), so your extenders run after this extension's: changes to settings that aren't registered yet are ignored.

### What's listed

- **Leave user profiles out** and **Leave tag pages out** remove those pages from the sitemap and disallow them in robots.txt.
- **Minimum comments for a profile to be listed** and **Minimum discussions for a tag to be listed** leave out profiles and tags with fewer, so search engines don't report near-empty pages as soft 404s. A profile or tag with exactly the minimum is listed. Both default to 5.

### Sitemap Elements

Control which elements are included in your XML sitemaps:

- **Include priority values**: Optional hint, disabled by default; ignored by Google
- **Include change frequency values**: Optional hint, disabled by default; ignored by Google

Both default to off whenever no explicit choice is saved, including on existing forums. Explicitly saved choices are preserved. When change frequency is enabled, the extension calculates it from content activity.

### Homepage

The sitemap lists the homepage as `/`, whichever page is set as the homepage, and
not at that page's own address too. The "All Discussions" list (`/all`) is listed
when it isn't the homepage. In a `StaticUrls` query modifier, the `default` route
stands for the homepage and `index` for `/all`.

### Sitemap timestamps and optional hints

Installations without saved choices omit `priority` and `changefreq`; explicitly
saved choices are preserved. Google ignores both hints; see [Google’s sitemap guidance](https://developers.google.com/search/docs/crawling-indexing/sitemaps/build-sitemap).

The `lastmod` on each page URL describes content activity, not build time.
The sitemap index still records when its sitemap files were built.

- Discussions use `last_posted_at`, falling back to `created_at`. This tracks replies, not every edit, rename or deletion.
- Tags use their own `last_posted_at` when available.
- Pages use `updated_at`, falling back to `created_at`.
- The discussion-list homepage uses the latest guest-visible discussion activity through one indexed query, excluding discussions in hidden tags. Users, `/tags`, other registered static routes and custom homepages omit it; a custom homepage may have unrelated content.

For resource authors, `Resource::lastModifiedAt()` now returns `?Carbon`.
Existing overrides returning `Carbon` remain valid and are still called.
Overrides of User, Tag or StaticUrls that call `parent::lastModifiedAt()` must handle
null or supply their own timestamp. The base implementation remains unchanged
for third-party resources. No second timestamp hook is required.
Rebuild cached sitemaps after updating to apply these output changes.

### Performance Settings

- **Risky Performance Improvements**: For enterprise customers with millions of items. Reduces database response size but may break custom visibility scopes or slug drivers.

## Server Configuration

### Nginx Configuration

If accessing `/sitemap.xml` or `/robots.txt` results in nginx 404 errors, add these rules:

```nginx
# FoF Sitemap & Robots — Flarum handles everything
location = /sitemap.xml {
    rewrite ^ /index.php?$query_string last;
    add_header Cache-Control "max-age=0";
}

location ^~ /sitemap- {
    rewrite ^ /index.php?$query_string last;
    add_header Cache-Control "max-age=0";
}

location = /robots.txt {
    rewrite ^ /index.php?$query_string last;
    add_header Cache-Control "max-age=0";
}
```

## Troubleshooting

### Regenerating Sitemaps

If you've updated the extension or changed storage settings:

```bash
php flarum fof:sitemap:build
```

### Debug Logging

When Flarum is in debug mode, the extension provides detailed logging for:
- Sitemap generation and serving
- Content proxying from external storage
- Route parameter extraction
- Request handling issues

Check your Flarum logs (`storage/logs/`) for detailed information.

## Acknowledgments

The initial version of this extension was sponsored by [profesionalreview.com](https://www.profesionalreview.com/).

## Links

- [![OpenCollective](https://img.shields.io/badge/donate-friendsofflarum-44AEE5?style=for-the-badge&logo=open-collective)](https://opencollective.com/fof/donate)
- [Flarum Discuss post](https://discuss.flarum.org/d/14941)
- [Source code on GitHub](https://github.com/FriendsOfFlarum/sitemap)
- [Report an issue](https://github.com/FriendsOFflarum/sitemap/issues)
- [Download via Packagist](https://packagist.org/packages/fof/sitemap)

### Cached build safety

A completed build publishes the index before removing surplus `sitemap-N.xml`
files. Disk builds use an atomic cache lock across generation, publication and
cleanup, so overlapping scheduler, command and queue builds cannot prune each
other's files. All builders sharing sitemap storage must share the same cache.
This needs a cache driver with atomic, renewable locks (the default file cache,
Redis, Memcached and database caches all have them). With a custom cache driver
that has none, builds still run but aren't protected from overlapping, and a
warning is logged. The ten-minute lease is renewed during generation and
before writes, publication and cleanup; a killed process therefore cannot block
future builds permanently. Losing the lease aborts publication and pruning.
Do not clear the shared cache during a build. A competing build is skipped:
`fof:sitemap:build` says so and exits with code 1, and every skipped build is
logged. Settings changed during a build take effect on the next scheduled build.
Publication failure preserves the old index and surplus sets, but existing set
files can already have been overwritten; this is not an atomic content snapshot.
Cleanup failures are reported as build failures, since stale URLs remain served.
The previously published index remains available throughout.
