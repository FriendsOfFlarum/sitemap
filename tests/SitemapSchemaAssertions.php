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

namespace FoF\Sitemap\Tests;

trait SitemapSchemaAssertions
{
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
        $useInternalErrors = libxml_use_internal_errors(true);
        libxml_clear_errors();

        $dom = new \DOMDocument();
        $wellFormed = $dom->loadXML($xml);
        $valid = $wellFormed && $dom->schemaValidate(__DIR__.'/fixtures/sitemap-xhtml.xsd');
        $errors = array_map(fn (\LibXMLError $error) => trim($error->message), libxml_get_errors());

        libxml_clear_errors();
        libxml_use_internal_errors($useInternalErrors);

        $this->assertTrue($wellFormed, 'XML should be well-formed: '.implode(', ', $errors));

        if (!$valid && $errors === []) {
            $errors[] = 'Schema validation failed without a libxml error';
        }

        return $errors;
    }
}
