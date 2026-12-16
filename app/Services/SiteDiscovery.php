<?php

namespace App\Services;

use XMLWriter;

class SiteDiscovery
{
    public const DESCRIPTION = 'ATS CV Detector helps job seekers build a CV, check its ATS readability, and compare it with a job description.';

    public const TOOL_NAME = 'get_ats_cv_detector_guide';

    public const TOOL_DESCRIPTION = 'Read the ATS CV Detector guide for CV tools, account requirements, pricing links, and support.';

    public function url(string $route): string
    {
        return rtrim(config('app.url'), '/').route($route, absolute: false);
    }

    public function organization(): array
    {
        $address = array_filter(array_map(fn ($value) => trim((string) $value), config('site-discovery.address')));

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Organization',
            '@id' => $this->url('home').'#organization',
            'name' => 'ATS CV Detector',
            'url' => $this->url('home'),
            'logo' => $this->url('home').'logo.png',
            'email' => config('billing.support_email'),
            'telephone' => trim((string) config('site-discovery.telephone')),
            'address' => $address ? ['@type' => 'PostalAddress', ...$address] : null,
            'sameAs' => array_values(config('site-discovery.profiles')),
        ]);
    }

    public function sitemap(): string
    {
        $xml = new XMLWriter;
        $xml->openMemory();
        $xml->setIndent(true);
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElementNs(null, 'urlset', 'http://www.sitemaps.org/schemas/sitemap/0.9');

        foreach (config('site-discovery.pages') as $route => $page) {
            $xml->startElement('url');
            $xml->writeElement('loc', $this->url($route));
            $xml->writeElement('lastmod', $page['lastmod']);
            $xml->endElement();
        }

        $xml->endDocument();

        return $xml->outputMemory();
    }

    public function markdown(): string
    {
        return '# ATS CV Detector'."\n\n".self::DESCRIPTION.<<<'MARKDOWN'


## How it works

1. Upload your existing CV or start one in the CV builder.
2. Paste a job description to use the Job-to-CV ATS Detector.
3. Review the match, strengths, gaps, and suggestions. The score is guidance and does not come from an employer's ATS.
4. Review any AI-assisted edits. The CV builder can export PDF and editable Word (.docx) files.

## Accounts, plans, and privacy

Registration is free. The basic ATS Checker does not require a job description or use AI credits. The Job-to-CV ATS Detector and optional AI rewriting use credits. See the current plans for prices and allowances.

When you use AI analysis or rewriting, the service sends CV text and the job description to OpenAI. The privacy policy describes how to request access to or deletion of account data.

## Public pages

MARKDOWN."\n".$this->pageLinks();
    }

    public function llms(): string
    {
        return "# ATS CV Detector\n\n> ".self::DESCRIPTION."\n\n"
            ."## Overview\n\n"
            .'- [Homepage guide]('.$this->url('site.markdown')."): How the CV tools, accounts, and AI credits work.\n"
            .$this->pageLinks();
    }

    public function linkHeader(): string
    {
        return '<'.$this->url('site.llms').'>; rel="alternate"; type="text/plain", '
            .'<'.$this->url('site.markdown').'>; rel="alternate"; type="text/markdown"';
    }

    private function pageLinks(): string
    {
        $links = '';
        foreach (config('site-discovery.pages') as $route => $page) {
            $links .= '- ['.$page['title'].']('.$this->url($route).")\n";
        }

        return $links;
    }
}
