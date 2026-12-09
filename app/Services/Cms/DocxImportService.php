<?php

namespace App\Services\Cms;

use App\Services\HtmlSanitizerService;
use App\Services\ImageService;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Extracts structured HTML, title, excerpt, and WebP images safely from uploaded .docx files.
 */
class DocxImportService
{
    private const NS_WORD = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    private const NS_REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const NS_DRAWING = 'http://schemas.openxmlformats.org/drawingml/2006/main';

    private const NS_VML = 'urn:schemas-microsoft-com:vml';

    private const MAX_ZIP_ENTRIES = 250;

    private const MAX_SINGLE_ENTRY_BYTES = 10 * 1024 * 1024;

    private const MAX_TOTAL_UNCOMPRESSED_BYTES = 25 * 1024 * 1024;

    private const MAX_IMAGES_PER_DOCUMENT = 15;

    public function __construct(
        private readonly ImageService $images,
        private readonly HtmlSanitizerService $sanitizer,
    ) {}

    /**
     * Parse a .docx file into draft article fields and store extracted images as WebP.
     *
     * @return array{
     *     title: string,
     *     excerpt: string,
     *     body_html: string,
     *     cover_url: string|null,
     *     extracted_images: list<string>,
     *     stored_paths: list<string>
     * }
     */
    public function parseUploadedDocx(UploadedFile $file): array
    {
        $realPath = $file->getRealPath();
        if (! $realPath || ! is_file($realPath)) {
            throw new RuntimeException('File .docx tidak dapat dibaca dari penyimpanan sementara.');
        }

        $zip = new ZipArchive;
        if ($zip->open($realPath) !== true) {
            throw new RuntimeException('File "'.$file->getClientOriginalName().'" bukan arsip .docx yang valid.');
        }

        $storedPaths = [];

        try {
            $this->assertSafeZipArchive($zip);

            $documentXml = $this->readZipEntry($zip, 'word/document.xml');
            if ($documentXml === null) {
                throw new RuntimeException('Struktur word/document.xml tidak ditemukan di "'.$file->getClientOriginalName().'".');
            }

            $relsXml = $this->readZipEntry($zip, 'word/_rels/document.xml.rels');
            $numberingXml = $this->readZipEntry($zip, 'word/numbering.xml');

            $relationships = $this->parseRelationships($relsXml);
            $numberingFormats = $this->parseNumberingFormats($numberingXml);

            $docDom = $this->loadXmlDom($documentXml);
            $xpath = new DOMXPath($docDom);
            $xpath->registerNamespace('w', self::NS_WORD);
            $xpath->registerNamespace('r', self::NS_REL);
            $xpath->registerNamespace('a', self::NS_DRAWING);
            $xpath->registerNamespace('v', self::NS_VML);

            $mediaUrls = [];
            $extractedImages = [];
            $coverUrl = null;
            $firstImageUsedAsCover = false;

            $resolveImageUrl = function (string $relId) use (
                $zip,
                $relationships,
                &$mediaUrls,
                &$extractedImages,
                &$storedPaths,
                &$coverUrl,
                &$firstImageUsedAsCover,
            ): ?array {
                if (array_key_exists($relId, $mediaUrls)) {
                    return $mediaUrls[$relId];
                }

                $rel = $relationships[$relId] ?? null;
                if (! $rel || $rel['external']) {
                    return null;
                }

                $entryPath = $this->normalizeWordTarget($rel['target']);
                if (! $entryPath || ! str_starts_with($entryPath, 'word/media/')) {
                    return null;
                }

                if (count($extractedImages) >= self::MAX_IMAGES_PER_DOCUMENT) {
                    return null;
                }

                $binary = $this->readZipEntry($zip, $entryPath);
                if ($binary === null) {
                    return null;
                }

                $directory = $firstImageUsedAsCover ? 'news-inline' : 'posts';
                $maxWidth = $firstImageUsedAsCover ? 1400 : 1600;
                $stored = $this->images->storeBinaryAsWebp($binary, $directory, maxWidth: $maxWidth);
                if (! $stored) {
                    return null;
                }

                $url = Storage::url($stored);
                $storedPaths[] = $stored;
                $extractedImages[] = $url;

                $isCover = false;
                if (! $firstImageUsedAsCover) {
                    $firstImageUsedAsCover = true;
                    $coverUrl = $url;
                    $isCover = true;
                }

                $mediaUrls[$relId] = ['url' => $url, 'is_cover' => $isCover];

                return $mediaUrls[$relId];
            };

            $blocks = [];
            $detectedTitle = null;
            $bodyNode = $xpath->query('/w:document/w:body')->item(0);

            if ($bodyNode instanceof DOMNode) {
                $blocks = $this->parseBodyBlocks($xpath, $bodyNode, $relationships, $numberingFormats, $resolveImageUrl, $detectedTitle);
            }

            $rawHtml = implode("\n", array_filter($blocks));
            $cleanBody = $this->sanitizer->clean($rawHtml);

            if (trim(strip_tags($cleanBody)) === '' && $coverUrl === null && count($extractedImages) === 0) {
                throw new RuntimeException('Dokumen "'.$file->getClientOriginalName().'" tidak berisi teks maupun gambar yang bisa diimpor.');
            }

            if (trim(strip_tags($cleanBody)) === '') {
                $fallbackParagraph = e($detectedTitle ?: pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME));
                $cleanBody = "<p>{$fallbackParagraph}</p>";
            }

            $fallbackName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
            $fallbackTitle = trim(preg_replace('/[-_]+/', ' ', $fallbackName) ?: $fallbackName);
            $title = Str::limit(trim((string) ($detectedTitle ?: $fallbackTitle)), 150, '');
            $excerpt = Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags($cleanBody)) ?: ''), 180);

            return [
                'title' => $title !== '' ? $title : 'Artikel Impor Kun Karima',
                'excerpt' => $excerpt,
                'body_html' => $cleanBody,
                'cover_url' => $coverUrl,
                'extracted_images' => $extractedImages,
                'stored_paths' => $storedPaths,
            ];
        } catch (\Throwable $exception) {
            $this->cleanupStoredPaths($storedPaths);

            if ($exception instanceof RuntimeException) {
                throw $exception;
            }

            throw new RuntimeException('Gagal memproses file "'.$file->getClientOriginalName().'": '.$exception->getMessage(), 0, $exception);
        } finally {
            $zip->close();
        }
    }

    /**
     * Delete temporary stored image paths on aborted or rolled-back batch imports.
     *
     * @param  list<string>  $paths
     */
    public function cleanupStoredPaths(array $paths): void
    {
        foreach ($paths as $path) {
            $this->images->delete($path);
        }
    }

    private function assertSafeZipArchive(ZipArchive $zip): void
    {
        $count = $zip->numFiles;
        if ($count < 1 || $count > self::MAX_ZIP_ENTRIES) {
            throw new RuntimeException('Isi arsip .docx melebihi batas jumlah entri yang diizinkan.');
        }

        $totalSize = 0;
        for ($i = 0; $i < $count; $i++) {
            $stat = $zip->statIndex($i);
            if (! is_array($stat)) {
                continue;
            }

            $name = str_replace('\\', '/', (string) ($stat['name'] ?? ''));
            if ($name === '' || str_starts_with($name, '/') || str_contains($name, '..')) {
                throw new RuntimeException('Path entri berbahaya ditemukan di dalam file .docx.');
            }

            $entrySize = (int) ($stat['size'] ?? 0);
            if ($entrySize > self::MAX_SINGLE_ENTRY_BYTES) {
                throw new RuntimeException('Ukuran komponen di dalam file .docx terlalu besar.');
            }

            $totalSize += max(0, $entrySize);
            if ($totalSize > self::MAX_TOTAL_UNCOMPRESSED_BYTES) {
                throw new RuntimeException('Total ukuran ekstrak file .docx melebihi batas aman 25 MB.');
            }
        }
    }

    private function readZipEntry(ZipArchive $zip, string $entryName): ?string
    {
        $index = $zip->locateName($entryName);
        if ($index === false) {
            return null;
        }

        $stat = $zip->statIndex($index);
        if (is_array($stat) && (int) ($stat['size'] ?? 0) > self::MAX_SINGLE_ENTRY_BYTES) {
            throw new RuntimeException("Ukuran entri {$entryName} melebihi batas aman.");
        }

        $content = $zip->getFromIndex($index);

        return is_string($content) ? $content : null;
    }

    private function loadXmlDom(string $xml): DOMDocument
    {
        $prev = libxml_use_internal_errors(true);
        $dom = new DOMDocument;
        $loaded = $dom->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        if (! $loaded) {
            throw new RuntimeException('Struktur XML di dalam file .docx tidak dapat dibaca.');
        }

        return $dom;
    }

    /**
     * @return array<string, array{target: string, external: bool}>
     */
    private function parseRelationships(?string $xml): array
    {
        if (! $xml) {
            return [];
        }

        $dom = $this->loadXmlDom($xml);
        $rels = [];

        foreach ($dom->getElementsByTagName('Relationship') as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }
            $id = $node->getAttribute('Id');
            $target = $node->getAttribute('Target');
            if ($id !== '' && $target !== '') {
                $rels[$id] = [
                    'target' => $target,
                    'external' => strtolower($node->getAttribute('TargetMode')) === 'external',
                ];
            }
        }

        return $rels;
    }

    /**
     * @return array<string, 'ol'|'ul'>
     */
    private function parseNumberingFormats(?string $xml): array
    {
        if (! $xml) {
            return [];
        }

        $dom = $this->loadXmlDom($xml);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('w', self::NS_WORD);

        $abstractFormats = [];
        foreach ($xpath->query('//w:abstractNum') as $absNode) {
            if (! $absNode instanceof DOMElement) {
                continue;
            }
            $absId = $absNode->getAttributeNS(self::NS_WORD, 'abstractNumId') ?: $absNode->getAttribute('w:abstractNumId');
            $numFmtNode = $xpath->query('.//w:lvl[1]/w:numFmt', $absNode)->item(0);
            $fmt = $numFmtNode instanceof DOMElement
                ? ($numFmtNode->getAttributeNS(self::NS_WORD, 'val') ?: $numFmtNode->getAttribute('w:val'))
                : 'bullet';
            if ($absId !== '') {
                $abstractFormats[$absId] = in_array($fmt, ['decimal', 'lowerLetter', 'upperLetter', 'lowerRoman', 'upperRoman'], true)
                    ? 'ol'
                    : 'ul';
            }
        }

        $numFormats = [];
        foreach ($xpath->query('//w:num') as $numNode) {
            if (! $numNode instanceof DOMElement) {
                continue;
            }
            $numId = $numNode->getAttributeNS(self::NS_WORD, 'numId') ?: $numNode->getAttribute('w:numId');
            $absRef = $xpath->query('./w:abstractNumId', $numNode)->item(0);
            $absId = $absRef instanceof DOMElement
                ? ($absRef->getAttributeNS(self::NS_WORD, 'val') ?: $absRef->getAttribute('w:val'))
                : '';
            if ($numId !== '' && isset($abstractFormats[$absId])) {
                $numFormats[$numId] = $abstractFormats[$absId];
            }
        }

        return $numFormats;
    }

    private function normalizeWordTarget(string $target): ?string
    {
        $normalized = str_replace('\\', '/', ltrim($target, '/'));
        if (str_contains($normalized, '..')) {
            return null;
        }

        return str_starts_with($normalized, 'word/') ? $normalized : 'word/'.$normalized;
    }

    /**
     * @param  array<string, array{target: string, external: bool}>  $relationships
     * @param  array<string, 'ol'|'ul'>  $numberingFormats
     * @param  callable(string): (?array{url: string, is_cover: bool})  $resolveImageUrl
     * @return list<string>
     */
    private function parseBodyBlocks(
        DOMXPath $xpath,
        DOMNode $bodyNode,
        array $relationships,
        array $numberingFormats,
        callable $resolveImageUrl,
        ?string &$detectedTitle,
    ): array {
        $blocks = [];
        $openListTag = null;
        $listItems = [];

        $flushList = function () use (&$blocks, &$openListTag, &$listItems): void {
            if ($openListTag && count($listItems) > 0) {
                $blocks[] = "<{$openListTag}>\n".implode("\n", $listItems)."\n</{$openListTag}>";
            }
            $openListTag = null;
            $listItems = [];
        };

        foreach ($this->iterBodyElements($bodyNode) as $child) {
            if ($child->localName === 'p') {
                $parsed = $this->parseParagraph($xpath, $child, $relationships, $numberingFormats, $resolveImageUrl);

                if ($detectedTitle === null && $parsed['plain_text'] !== '' && count($blocks) === 0 && count($listItems) === 0) {
                    $looksLikeStandaloneTitle = $parsed['is_title_style']
                        || $parsed['heading_tag'] !== null
                        || (mb_strlen($parsed['plain_text']) <= 110 && ! str_ends_with($parsed['plain_text'], '.') && $parsed['is_fully_bold']);

                    if ($looksLikeStandaloneTitle) {
                        $detectedTitle = $parsed['plain_text'];
                        foreach ($parsed['inline_images'] as $imgHtml) {
                            $blocks[] = $imgHtml;
                        }

                        continue;
                    }
                }

                if ($parsed['list_tag'] !== null) {
                    if ($openListTag !== null && $openListTag !== $parsed['list_tag']) {
                        $flushList();
                    }
                    $openListTag = $parsed['list_tag'];
                    if ($parsed['inner_html'] !== '') {
                        $listItems[] = '<li>'.$parsed['inner_html'].'</li>';
                    }
                    foreach ($parsed['inline_images'] as $imgHtml) {
                        $flushList();
                        $blocks[] = $imgHtml;
                    }

                    continue;
                }

                $flushList();

                if ($parsed['inner_html'] !== '') {
                    if ($parsed['heading_tag'] !== null) {
                        $blocks[] = "<{$parsed['heading_tag']}>{$parsed['inner_html']}</{$parsed['heading_tag']}>";
                    } else {
                        $segments = preg_split('/(?:<br\s*\/?>\s*){2,}/i', $parsed['inner_html']) ?: [$parsed['inner_html']];
                        foreach ($segments as $segment) {
                            $trimmedSeg = trim($segment);
                            if ($trimmedSeg !== '') {
                                $blocks[] = "<p>{$trimmedSeg}</p>";
                            }
                        }
                    }
                }

                foreach ($parsed['inline_images'] as $imgHtml) {
                    $blocks[] = $imgHtml;
                }
            } elseif ($child->localName === 'tbl') {
                $flushList();
                foreach ($xpath->query('.//w:p', $child) as $cellParagraph) {
                    if (! $cellParagraph instanceof DOMElement) {
                        continue;
                    }
                    $parsed = $this->parseParagraph($xpath, $cellParagraph, $relationships, $numberingFormats, $resolveImageUrl);
                    if ($parsed['inner_html'] !== '') {
                        $blocks[] = '<p>'.$parsed['inner_html'].'</p>';
                    }
                    foreach ($parsed['inline_images'] as $imgHtml) {
                        $blocks[] = $imgHtml;
                    }
                }
            }
        }

        $flushList();

        return $blocks;
    }

    /**
     * @param  array<string, array{target: string, external: bool}>  $relationships
     * @param  array<string, 'ol'|'ul'>  $numberingFormats
     * @param  callable(string): (?array{url: string, is_cover: bool})  $resolveImageUrl
     * @return array{
     *     inner_html: string,
     *     plain_text: string,
     *     heading_tag: string|null,
     *     is_title_style: bool,
     *     is_fully_bold: bool,
     *     list_tag: 'ol'|'ul'|null,
     *     inline_images: list<string>
     * }
     */
    private function parseParagraph(
        DOMXPath $xpath,
        DOMElement $paragraph,
        array $relationships,
        array $numberingFormats,
        callable $resolveImageUrl,
    ): array {
        $styleNode = $xpath->query('./w:pPr/w:pStyle', $paragraph)->item(0);
        $styleVal = $styleNode instanceof DOMElement
            ? ($styleNode->getAttributeNS(self::NS_WORD, 'val') ?: $styleNode->getAttribute('w:val'))
            : '';

        $lowerStyle = strtolower($styleVal);
        $isTitleStyle = $lowerStyle === 'title';
        $headingTag = match ($lowerStyle) {
            'heading1', 'heading 1', '1' => 'h2',
            'heading2', 'heading 2', '2' => 'h2',
            'heading3', 'heading 3', '3', 'heading4', 'heading 4' => 'h3',
            default => null,
        };

        $listTag = null;
        $numIdNode = $xpath->query('./w:pPr/w:numPr/w:numId', $paragraph)->item(0);
        if ($numIdNode instanceof DOMElement) {
            $numId = $numIdNode->getAttributeNS(self::NS_WORD, 'val') ?: $numIdNode->getAttribute('w:val');
            if ($numId !== '' && $numId !== '0') {
                $listTag = $numberingFormats[$numId] ?? 'ul';
            }
        }

        $htmlParts = [];
        $plainParts = [];
        $inlineImages = [];

        foreach ($this->iterInlineElements($paragraph) as $node) {
            if ($node->localName === 'r') {
                $runResult = $this->parseRun($xpath, $node, $resolveImageUrl);
                $htmlParts[] = $runResult['html'];
                $plainParts[] = $runResult['plain'];
                foreach ($runResult['inline_images'] as $imgHtml) {
                    $inlineImages[] = $imgHtml;
                }
            } elseif ($node->localName === 'hyperlink') {
                $relId = $node->getAttributeNS(self::NS_REL, 'id') ?: $node->getAttribute('r:id');
                $href = $relationships[$relId]['target'] ?? '';
                $linkHtml = [];
                $linkPlain = [];

                foreach ($xpath->query('./w:r', $node) as $runNode) {
                    if (! $runNode instanceof DOMElement) {
                        continue;
                    }
                    $runResult = $this->parseRun($xpath, $runNode, $resolveImageUrl);
                    $linkHtml[] = $runResult['html'];
                    $linkPlain[] = $runResult['plain'];
                    foreach ($runResult['inline_images'] as $imgHtml) {
                        $inlineImages[] = $imgHtml;
                    }
                }

                $combinedHtml = implode('', $linkHtml);
                $combinedPlain = implode('', $linkPlain);
                if ($combinedHtml !== '') {
                    if (preg_match('/^https?:\/\//i', $href) === 1) {
                        $htmlParts[] = '<a href="'.e($href).'">'.$combinedHtml.'</a>';
                    } else {
                        $htmlParts[] = $combinedHtml;
                    }
                    $plainParts[] = $combinedPlain;
                }
            }
        }

        $innerHtml = $this->cleanFragmentedInlineHtml(implode('', $htmlParts));
        $plainText = trim(preg_replace('/[\s\x{00A0}]+/u', ' ', implode('', $plainParts)) ?: '');

        // Detect manual bullet/number prefixes typed directly into Word paragraphs.
        if ($listTag === null && $headingTag === null && $plainText !== '') {
            if (preg_match('/^(?:•|\-|\*)\s+(.+)$/u', $innerHtml, $m) === 1) {
                $listTag = 'ul';
                $innerHtml = trim($m[1]);
                $plainText = trim(preg_replace('/^(?:•|\-|\*)\s+/u', '', $plainText) ?: $plainText);
            } elseif (preg_match('/^\d+[\.\)]\s+(.+)$/u', $innerHtml, $m) === 1) {
                $listTag = 'ol';
                $innerHtml = trim($m[1]);
                $plainText = trim(preg_replace('/^\d+[\.\)]\s+/u', '', $plainText) ?: $plainText);
            }
        }

        $isFullyBold = $innerHtml !== ''
            && str_starts_with($innerHtml, '<strong>')
            && str_ends_with($innerHtml, '</strong>')
            && strip_tags($innerHtml) === strip_tags(substr($innerHtml, 8, -9));

        if ($headingTag === null && $listTag === null && $isFullyBold && mb_strlen($plainText) <= 85 && ! str_ends_with($plainText, '.')) {
            $headingTag = 'h3';
            $innerHtml = trim(substr($innerHtml, 8, -9));
        }

        return [
            'inner_html' => $innerHtml,
            'plain_text' => $plainText,
            'heading_tag' => $headingTag,
            'is_title_style' => $isTitleStyle,
            'is_fully_bold' => $isFullyBold,
            'list_tag' => $listTag,
            'inline_images' => $inlineImages,
        ];
    }

    /**
     * Yield top-level paragraphs and tables, unwrapping <w:sdt> content controls cleanly.
     *
     * @return list<DOMElement>
     */
    private function iterBodyElements(DOMNode $container): array
    {
        $elements = [];
        foreach ($container->childNodes as $child) {
            if (! $child instanceof DOMElement || $child->namespaceURI !== self::NS_WORD) {
                continue;
            }
            if (in_array($child->localName, ['p', 'tbl'], true)) {
                $elements[] = $child;
            } elseif (in_array($child->localName, ['sdt', 'sdtContent'], true)) {
                foreach ($this->iterBodyElements($child) as $nested) {
                    $elements[] = $nested;
                }
            }
        }

        return $elements;
    }

    /**
     * Yield inline run/hyperlink elements, unwrapping tracked <w:ins> and <w:sdt> wrappers.
     *
     * @return list<DOMElement>
     */
    private function iterInlineElements(DOMNode $container): array
    {
        $elements = [];
        foreach ($container->childNodes as $child) {
            if (! $child instanceof DOMElement || $child->namespaceURI !== self::NS_WORD) {
                continue;
            }
            if (in_array($child->localName, ['r', 'hyperlink'], true)) {
                $elements[] = $child;
            } elseif (in_array($child->localName, ['ins', 'sdt', 'sdtContent', 'smartTag'], true)) {
                foreach ($this->iterInlineElements($child) as $nested) {
                    $elements[] = $nested;
                }
            }
        }

        return $elements;
    }

    private function cleanFragmentedInlineHtml(string $html): string
    {
        $cleaned = str_replace("\u{00A0}", ' ', $html);
        $cleaned = preg_replace('/<\/strong>\s*<strong>/i', ' ', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/<\/em>\s*<em>/i', ' ', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/<(strong|em)>\s*<\/\1>/i', '', $cleaned) ?? $cleaned;

        return trim(preg_replace('/ {2,}/', ' ', $cleaned) ?? $cleaned);
    }

    /**
     * @param  callable(string): (?array{url: string, is_cover: bool})  $resolveImageUrl
     * @return array{html: string, plain: string, inline_images: list<string>}
     */
    private function parseRun(DOMXPath $xpath, DOMElement $run, callable $resolveImageUrl): array
    {
        $isBold = $this->hasEnabledRunFormatting($xpath->query('./w:rPr/w:b', $run)->item(0));
        $isItalic = $this->hasEnabledRunFormatting($xpath->query('./w:rPr/w:i', $run)->item(0));

        $textParts = [];
        $inlineImages = [];

        foreach ($run->childNodes as $child) {
            if (! $child instanceof DOMElement || $child->namespaceURI !== self::NS_WORD) {
                continue;
            }

            if ($child->localName === 't' || $child->localName === 'delText') {
                $textParts[] = $child->textContent;
            } elseif ($child->localName === 'br' || $child->localName === 'cr') {
                $textParts[] = "\n";
            } elseif ($child->localName === 'tab') {
                $textParts[] = ' ';
            } elseif ($child->localName === 'drawing' || $child->localName === 'pict') {
                foreach ($xpath->query('.//a:blip', $child) as $blip) {
                    if (! $blip instanceof DOMElement) {
                        continue;
                    }
                    $relId = $blip->getAttributeNS(self::NS_REL, 'embed') ?: $blip->getAttribute('r:embed');
                    if ($relId !== '') {
                        $resolved = $resolveImageUrl($relId);
                        if ($resolved && ! $resolved['is_cover']) {
                            $inlineImages[] = '<p><img src="'.e($resolved['url']).'" alt="Dokumentasi kegiatan"></p>';
                        }
                    }
                }

                foreach ($xpath->query('.//v:imagedata', $child) as $vmlImg) {
                    if (! $vmlImg instanceof DOMElement) {
                        continue;
                    }
                    $relId = $vmlImg->getAttributeNS(self::NS_REL, 'id') ?: $vmlImg->getAttribute('r:id');
                    if ($relId !== '') {
                        $resolved = $resolveImageUrl($relId);
                        if ($resolved && ! $resolved['is_cover']) {
                            $inlineImages[] = '<p><img src="'.e($resolved['url']).'" alt="Dokumentasi kegiatan"></p>';
                        }
                    }
                }
            }
        }

        $plain = implode('', $textParts);
        if ($plain === '') {
            return ['html' => '', 'plain' => '', 'inline_images' => $inlineImages];
        }

        $html = str_replace("\n", '<br>', e($plain));
        if ($isItalic) {
            $html = "<em>{$html}</em>";
        }
        if ($isBold) {
            $html = "<strong>{$html}</strong>";
        }

        return ['html' => $html, 'plain' => $plain, 'inline_images' => $inlineImages];
    }

    private function hasEnabledRunFormatting(?DOMNode $node): bool
    {
        if (! $node instanceof DOMElement) {
            return false;
        }

        $val = strtolower($node->getAttributeNS(self::NS_WORD, 'val') ?: $node->getAttribute('w:val'));

        return ! in_array($val, ['0', 'false', 'off'], true);
    }
}
