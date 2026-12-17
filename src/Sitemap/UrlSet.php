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

namespace FoF\Sitemap\Sitemap;

use Flarum\Settings\SettingsRepositoryInterface;
use FoF\Sitemap\Exceptions\SetLimitReachedException;
use FoF\Sitemap\Exceptions\SetSizeLimitReachedException;
use Illuminate\Support\Str;
use XMLWriter;

class UrlSet
{
    const AMOUNT_LIMIT = 50000;

    /**
     * Maximum size in bytes of the uncompressed XML of a set (50 MB, as per sitemaps.org).
     */
    const SIZE_LIMIT = 52428800;

    /**
     * @var Url[]
     */
    public $urls = [];

    /**
     * Bytes of the set's XML so far: the envelope plus the <url> entries.
     */
    private int $bytes = 0;

    private ?XMLWriter $measuringWriter = null;

    public function add(Url $url)
    {
        if (count($this->urls) >= static::AMOUNT_LIMIT) {
            throw new SetLimitReachedException();
        }

        // $urls is public: a caller that cleared it reuses the set from scratch.
        if ($this->urls === []) {
            $this->bytes = strlen($this->renderDocument([], false, false));
        }

        $urlBytes = strlen($this->renderFragment($url));

        if ($this->bytes + $urlBytes > static::SIZE_LIMIT) {
            throw new SetSizeLimitReachedException('Sitemap URL '.Str::limit($url->location, 100).' ('.$urlBytes.' bytes) does not fit in a set of '.static::SIZE_LIMIT.' bytes');
        }

        $this->urls[] = $url;
        $this->bytes += $urlBytes;
    }

    public function addUrl($location, $lastModified = null, $changeFrequency = null, $priority = null, $alternatives = null)
    {
        $this->add(new Url($location, $lastModified, $changeFrequency, $priority, $alternatives));
    }

    public function toXml(): string
    {
        $settings = resolve(SettingsRepositoryInterface::class);
        $includeChangefreq = $settings->get('fof-sitemap.include_changefreq') ?? false;
        $includePriority = $settings->get('fof-sitemap.include_priority') ?? false;

        return $this->renderDocument($this->urls, $includeChangefreq, $includePriority);
    }

    /**
     * @param Url[] $urls
     */
    private function renderDocument(array $urls, bool $includeChangefreq, bool $includePriority): string
    {
        $writer = new XMLWriter();
        $writer->openMemory();
        // Disable indentation to reduce memory overhead
        $writer->setIndent(false);

        $writer->startDocument('1.0', 'UTF-8');
        $writer->startElement('urlset');
        $writer->writeAttribute('xmlns', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        $writer->writeAttribute('xmlns:xhtml', 'http://www.w3.org/1999/xhtml');

        foreach ($urls as $url) {
            $this->renderUrl($writer, $url, $includeChangefreq, $includePriority);
        }

        $writer->fullEndElement(); // urlset: an empty set then renders exactly the envelope add() reserves
        $writer->endDocument();

        return $writer->outputMemory();
    }

    /**
     * Render the <url> entry as toXml() would with changefreq and priority enabled, so its length is an upper bound
     * whatever the settings are when the set is written.
     */
    private function renderFragment(Url $url): string
    {
        if ($this->measuringWriter === null) {
            $this->measuringWriter = new XMLWriter();
            $this->measuringWriter->openMemory();
            $this->measuringWriter->setIndent(false);
            // Without a UTF-8 document, libxml writes non-ASCII attribute values as character references.
            $this->measuringWriter->startDocument('1.0', 'UTF-8');
            $this->measuringWriter->outputMemory(true);
        }

        $this->renderUrl($this->measuringWriter, $url, true, true);

        return $this->measuringWriter->outputMemory(true);
    }

    /**
     * Render a single URL entry as XML.
     * Separated for clarity and maintainability.
     */
    private function renderUrl(XMLWriter $writer, Url $url, bool $includeChangefreq, bool $includePriority): void
    {
        $writer->startElement('url');

        $writer->writeElement('loc', $url->location);

        // Last modification date
        if ($url->lastModified) {
            $writer->writeElement('lastmod', $url->lastModified->toW3cString());
        }

        // Change frequency (optional based on settings)
        if ($url->changeFrequency && $includeChangefreq) {
            $writer->writeElement('changefreq', $url->changeFrequency);
        }

        // Priority (optional based on settings)
        if ($url->priority && $includePriority) {
            $writer->writeElement('priority', (string) $url->priority);
        }

        // Alternates last: the sitemap schema allows foreign elements only after <priority>
        if ($url->alternatives) {
            foreach ($url->alternatives as $alt) {
                $writer->startElement('xhtml:link');
                $writer->writeAttribute('rel', 'alternate');
                $writer->writeAttribute('hreflang', $alt->hreflang);
                $writer->writeAttribute('href', $alt->href);
                $writer->endElement(); // xhtml:link
            }
        }

        $writer->endElement(); // url
    }
}
