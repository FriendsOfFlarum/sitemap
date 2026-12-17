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

namespace FoF\Sitemap\Tests\integration;

trait XmlSitemapTestTrait
{
    private function parseXmlWithNamespace(string $xml): \DOMXPath
    {
        $dom = new \DOMDocument();
        $result = $dom->loadXML($xml);
        $this->assertTrue($result, 'XML should be well-formed');

        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('sm', 'http://www.sitemaps.org/schemas/sitemap/0.9');

        return $xpath;
    }

    private function getSitemapUrls(string $sitemapIndexXml): array
    {
        $xpath = $this->parseXmlWithNamespace($sitemapIndexXml);
        $sitemaps = $xpath->query('//sm:sitemap/sm:loc');

        $urls = [];
        foreach ($sitemaps as $sitemap) {
            $urls[] = $sitemap->textContent;
        }

        return $urls;
    }

    private function getUrlsFromSitemap(string $sitemapXml): array
    {
        $xpath = $this->parseXmlWithNamespace($sitemapXml);
        $urlNodes = $xpath->query('//sm:url/sm:loc');

        $urls = [];
        foreach ($urlNodes as $urlNode) {
            $urls[] = $urlNode->textContent;
        }

        return $urls;
    }

    /**
     * Fetch the sitemap index and every set it lists, and return all URLs found in the sets.
     */
    private function getAllSitemapUrls(): array
    {
        $urls = [];

        foreach ($this->getAllSitemapSetBodies() as $sitemapBody) {
            $this->assertValidSitemapXml($sitemapBody);

            $urls = array_merge($urls, $this->getUrlsFromSitemap($sitemapBody));
        }

        return $urls;
    }

    /**
     * Fetch the sitemap index and every set it lists, and return the raw XML of each set.
     */
    private function getAllSitemapSetBodies(): array
    {
        $indexResponse = $this->send($this->request('GET', '/sitemap.xml'));
        $this->assertEquals(200, $indexResponse->getStatusCode());

        $bodies = [];

        foreach ($this->getSitemapUrls($indexResponse->getBody()->getContents()) as $sitemapUrl) {
            $sitemapResponse = $this->send($this->request('GET', parse_url($sitemapUrl, PHP_URL_PATH)));
            $this->assertEquals(200, $sitemapResponse->getStatusCode());

            $bodies[] = $sitemapResponse->getBody()->getContents();
        }

        return $bodies;
    }

    private function assertValidSitemapIndexXml(string $xml): void
    {
        // Check if XML is well-formed
        $dom = new \DOMDocument();
        $result = $dom->loadXML($xml);
        $this->assertTrue($result, 'XML should be well-formed');

        // Validate against official sitemap index schema
        $schemaPath = __DIR__.'/../fixtures/siteindex.xsd';
        libxml_use_internal_errors(true);
        $isValid = $dom->schemaValidate($schemaPath);
        if (!$isValid) {
            $errors = libxml_get_errors();
            $errorMessages = array_map(fn ($error) => trim($error->message), $errors);
            $this->fail('XML does not validate against sitemap index schema: '.implode(', ', $errorMessages));
        }
        $this->assertTrue($isValid, 'XML should validate against sitemap index schema');
        libxml_clear_errors();
    }

    private function assertValidSitemapXml(string $xml): void
    {
        $errors = $this->sitemapSchemaErrors($xml);

        $this->assertSame([], $errors, 'XML does not validate against sitemap schema: '.implode(', ', $errors));
    }

    /**
     * Validate against the official sitemap schema, with xhtml:link alternates allowed after <priority>.
     *
     * @return string[] the validation error messages
     */
    private function sitemapSchemaErrors(string $xml): array
    {
        $dom = new \DOMDocument();
        $this->assertTrue($dom->loadXML($xml), 'XML should be well-formed');

        $useInternalErrors = libxml_use_internal_errors(true);
        libxml_clear_errors();

        $dom->schemaValidate(__DIR__.'/../fixtures/sitemap-xhtml.xsd');
        $errors = array_map(fn (\LibXMLError $error) => trim($error->message), libxml_get_errors());

        libxml_clear_errors();
        libxml_use_internal_errors($useInternalErrors);

        return $errors;
    }
}
