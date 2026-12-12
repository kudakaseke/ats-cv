<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;
use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;
use Symfony\Component\Process\Process;

class CvPdfExtractor
{
    public function extract(string $path): array
    {
        if (config('cv_exports.driver') === 'remote') {
            try {
                return app(RemoteDocumentService::class)->extract($path);
            } catch (ValidationException $exception) {
                throw $exception;
            } catch (\Throwable $exception) {
                report($exception);
                abort(503, 'Document processing is temporarily unavailable. Please try again shortly.');
            }
        }
        if (config('cv_exports.driver') !== 'local') {
            abort(503, 'Document processing is not configured.');
        }
        try {
            if (function_exists('proc_open')) {
                $process = new Process([config('cv_exports.python'), base_path('scripts/extract-cv-pdf.py'), $path]);
                $process->setTimeout(20)->mustRun();
                $data = json_decode($process->getOutput(), true, 16, JSON_THROW_ON_ERROR);
            } else {
                $data = $this->extractWithPhp($path);
            }
            if (! is_string($data['text'] ?? null) || trim($data['text']) === '' || mb_strlen($data['text']) > 20000) {
                throw new \RuntimeException('Invalid PDF text.');
            }

            return $data;
        } catch (\Throwable $exception) {
            throw ValidationException::withMessages(['file' => 'This PDF could not be read. Use a text-based PDF up to 100 pages and 20,000 characters, without a password, or paste the resume text.']);
        }
    }

    private function extractWithPhp(string $path): array
    {
        if (! is_file($path) || filesize($path) > 5 * 1024 * 1024) {
            throw new \RuntimeException('Invalid PDF file size.');
        }

        $config = new Config;
        $config->setRetainImageContent(false);
        $config->setDecodeMemoryLimit(16 * 1024 * 1024);
        $pages = (new Parser(config: $config))->parseFile($path)->getPages();
        if (count($pages) > 100) {
            throw new \RuntimeException('Too many PDF pages.');
        }

        $text = '';
        foreach ($pages as $page) {
            $pageText = trim($page->getText());
            if ($pageText === '') {
                continue;
            }
            $text = $text === '' ? $pageText : $text."\n".$pageText;
            if (mb_strlen($text) > 20000) {
                throw new \RuntimeException('Too much PDF text.');
            }
        }

        return ['text' => $text, 'pages' => count($pages), 'extractor' => 'smalot'];
    }
}
