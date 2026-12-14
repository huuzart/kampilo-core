<?php

namespace Kampilo\Contracts\RichText;

use JsonException;

/**
 * Framework-neutral versioned document. Only validated structures reach renderers.
 * Profiles select a subset of the fixed security schema; they never add nodes.
 */
final class RichTextDocument
{
    public const SCHEMA_VERSION = 1;

    private int $nodes = 0;

    private int $characters = 0;

    /** @param array<string,mixed> $content */
    private function __construct(private array $content, private string $profile, private RichTextLimits $limits) {}

    /** @param array<string,mixed> $value */
    public static function fromEnvelope(array $value, string $profile = 'basic', ?RichTextLimits $limits = null): self
    {
        $limits ??= new RichTextLimits;
        self::require(in_array($profile, ['basic', 'standard', 'advanced'], true), 'profile');
        self::keys($value, ['content', 'schemaVersion']);
        self::require(($value['schemaVersion'] ?? null) === self::SCHEMA_VERSION, 'schema_version');
        self::require(is_array($value['content'] ?? null), 'content');
        try {
            $bytes = strlen(json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        } catch (JsonException) {
            throw new RichTextFailure('rich_text_invalid_json');
        }
        self::require($bytes <= $limits->maxBytes, 'payload_limit');
        $document = new self([], $profile, $limits);
        $document->content = $document->validateNode($value['content'], 'root', 0);

        return $document;
    }

    public static function fromPlainText(string $text, string $profile = 'basic', ?RichTextLimits $limits = null): self
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $paragraphs = [];
        foreach (explode("\n", $text) as $line) {
            $paragraphs[] = $line === '' ? ['type' => 'paragraph'] : ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $line]]];
        }

        return self::fromEnvelope(['content' => ['type' => 'doc', 'content' => $paragraphs], 'schemaVersion' => self::SCHEMA_VERSION], $profile, $limits);
    }

    /** @return array{content:array<string,mixed>,schemaVersion:int} */
    public function toEnvelope(): array
    {
        return ['content' => $this->content, 'schemaVersion' => self::SCHEMA_VERSION];
    }

    public function toPlainText(): string
    {
        return $this->plain($this->content);
    }

    public function toHtml(string $target = 'web'): string
    {
        self::require(in_array($target, ['web', 'email', 'pdf'], true), 'render_target');

        return $this->html($this->content, $target);
    }

    /**
     * @param  array<string,mixed>  $node
     * @return array<string,mixed>
     */
    private function validateNode(array $node, string $parent, int $depth): array
    {
        self::require(++$this->nodes <= $this->limits->maxNodes && $depth <= $this->limits->maxDepth, 'structure_limit');
        self::keys($node, ['type', 'content', 'attrs', 'marks', 'text']);
        $type = $node['type'] ?? null;
        self::require(is_string($type), 'node_type');
        $blocks = ['paragraph', 'bulletList', 'orderedList'];
        if ($this->profile !== 'basic') {
            $blocks = [...$blocks, 'heading', 'blockquote', 'horizontalRule', 'table'];
        }
        $allowed = match ($parent) {
            'root' => ['doc'],
            'doc', 'blockquote', 'listItem', 'tableCell', 'tableHeader' => $blocks,
            'paragraph', 'heading' => ['text', 'hardBreak'],
            'bulletList', 'orderedList' => ['listItem'],
            'table' => ['tableRow'],
            'tableRow' => ['tableCell', 'tableHeader'],
            default => [],
        };
        self::require(in_array($type, $allowed, true), 'node_not_allowed');
        $result = ['type' => $type];
        if ($type === 'text') {
            self::require(! array_key_exists('content', $node) && ! array_key_exists('attrs', $node), 'text_fields');
            $text = $node['text'] ?? null;
            self::require(is_string($text) && $text !== '' && mb_check_encoding($text, 'UTF-8') && ! preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', $text), 'text');
            $text = str_replace(["\r\n", "\r"], "\n", $text);
            $this->characters += mb_strlen($text);
            self::require($this->characters <= $this->limits->maxTextCharacters, 'text_limit');
            $result['text'] = $text;
            if (array_key_exists('marks', $node)) {
                $result['marks'] = $this->validateMarks($node['marks']);
                if ($result['marks'] === []) {
                    unset($result['marks']);
                }
            }

            return $result;
        }
        self::require(! array_key_exists('text', $node) && ! array_key_exists('marks', $node), 'node_fields');
        $attrs = $this->validateAttributes($type, array_key_exists('attrs', $node) ? $node['attrs'] : []);
        if ($attrs !== []) {
            $result['attrs'] = $attrs;
        }
        if (in_array($type, ['hardBreak', 'horizontalRule'], true)) {
            self::require(! array_key_exists('content', $node), 'leaf_content');

            return $result;
        }
        $children = array_key_exists('content', $node) ? $node['content'] : [];
        self::require(is_array($children) && array_is_list($children), 'node_content');
        if ($type === 'doc' && $children === []) {
            $children = [['type' => 'paragraph']];
        }
        self::require(in_array($type, ['paragraph', 'heading', 'tableRow'], true) || count($children) > 0, 'empty_container');
        $content = [];
        foreach ($children as $child) {
            self::require(is_array($child), 'child');
            $content[] = $this->validateNode($child, $type, $depth + 1);
        }
        if ($type === 'listItem') {
            self::require(($content[0]['type'] ?? null) === 'paragraph', 'list_item_start');
        }
        if ($type === 'table') {
            $this->validateTable($content);
        }
        if ($content !== []) {
            $result['content'] = $content;
        }

        return $result;
    }

    /** @return list<array<string,mixed>> */
    private function validateMarks(mixed $marks): array
    {
        self::require(is_array($marks) && array_is_list($marks) && count($marks) <= 4, 'marks');
        $result = [];
        $seen = [];
        foreach ($marks as $mark) {
            self::require(is_array($mark), 'mark');
            self::keys($mark, ['type', 'attrs']);
            $type = $mark['type'] ?? null;
            self::require(is_string($type) && in_array($type, ['bold', 'italic', 'underline', 'link'], true) && ! isset($seen[$type]), 'mark_not_allowed');
            $seen[$type] = true;
            $attrs = $mark['attrs'] ?? [];
            self::require(is_array($attrs), 'mark_attrs');
            self::keys($attrs, $type === 'link' ? ['href'] : []);
            if ($type === 'link') {
                self::require(self::safeUrl($attrs['href'] ?? null), 'link_url');
                $result[] = ['type' => $type, 'attrs' => ['href' => $attrs['href']]];
            } else {
                $result[] = ['type' => $type];
            }
        }

        return $result;
    }

    public static function safeUrl(mixed $url): bool
    {
        if (! is_string($url) || strlen($url) > 2048 || $url === '' || preg_match('/[\s\x00-\x1F\x7F\\\\]/u', $url) || preg_match('/%(?:0[0-9a-f]|1[0-9a-f]|7f)/i', $url)) {
            return false;
        }
        $parts = parse_url($url);
        if ($parts === false || ! isset($parts['scheme']) || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }
        $scheme = strtolower($parts['scheme']);
        if ($scheme === 'mailto') {
            return ! isset($parts['query']) && ! isset($parts['fragment']) && filter_var($parts['path'] ?? '', FILTER_VALIDATE_EMAIL) !== false;
        }

        return in_array($scheme, ['http', 'https'], true) && isset($parts['host']) && $parts['host'] !== '' && filter_var($url, FILTER_VALIDATE_URL) !== false;
    }

    /** @return array<string,mixed> */
    private function validateAttributes(string $type, mixed $attrs): array
    {
        self::require(is_array($attrs), 'attrs');
        $allowed = match ($type) {
            'paragraph' => $this->profile === 'basic' ? [] : ['textAlign'],
            'heading' => ['level', 'textAlign'],
            'orderedList' => ['start'],
            'tableCell', 'tableHeader' => ['colspan', 'rowspan', 'colwidth'],
            default => [],
        };
        self::keys($attrs, $allowed);
        $result = [];
        if (isset($attrs['textAlign'])) {
            self::require(in_array($attrs['textAlign'], ['left', 'center', 'right', 'justify'], true), 'alignment');
            $result['textAlign'] = $attrs['textAlign'];
        }
        if ($type === 'heading') {
            self::require(in_array($attrs['level'] ?? null, [2, 3], true), 'heading_level');
            $result['level'] = $attrs['level'];
        }
        if ($type === 'orderedList' && isset($attrs['start'])) {
            self::require(is_int($attrs['start']) && $attrs['start'] >= 1 && $attrs['start'] <= 1000000, 'list_start');
            $result['start'] = $attrs['start'];
        }
        if (in_array($type, ['tableCell', 'tableHeader'], true)) {
            foreach (['colspan' => $this->limits->maxTableColumns, 'rowspan' => $this->limits->maxTableRows] as $key => $max) {
                $value = $attrs[$key] ?? 1;
                self::require(is_int($value) && $value >= 1 && $value <= $max, 'table_span');
                $result[$key] = $value;
            }
            if (isset($attrs['colwidth'])) {
                self::require(is_array($attrs['colwidth']) && array_is_list($attrs['colwidth']) && count($attrs['colwidth']) === $result['colspan'], 'table_width');
                foreach ($attrs['colwidth'] as $width) {
                    self::require(is_int($width) && $width >= 1 && $width <= 2000, 'table_width');
                }
                $result['colwidth'] = $attrs['colwidth'];
            }
        }

        return $result;
    }

    /** @param list<array<string,mixed>> $rows */
    private function validateTable(array $rows): void
    {
        $height = count($rows);
        self::require($height <= $this->limits->maxTableRows, 'table_size');
        $grid = [];
        $width = null;
        foreach ($rows as $y => $row) {
            $x = 0;
            foreach ($row['content'] ?? [] as $cell) {
                while (isset($grid[$y][$x])) {
                    $x++;
                }
                $cols = $cell['attrs']['colspan'];
                $lines = $cell['attrs']['rowspan'];
                self::require($x + $cols <= $this->limits->maxTableColumns && $y + $lines <= $height, 'table_size');
                for ($dy = 0; $dy < $lines; $dy++) {
                    for ($dx = 0; $dx < $cols; $dx++) {
                        self::require(! isset($grid[$y + $dy][$x + $dx]), 'table_overlap');
                        $grid[$y + $dy][$x + $dx] = true;
                    }
                }
                $x += $cols;
            }
            $width ??= count($grid[$y] ?? []);
            self::require($width > 0 && count($grid[$y] ?? []) === $width && max(array_keys($grid[$y])) === $width - 1, 'table_rectangle');
        }
    }

    /** @param array<string,mixed> $node */
    private function plain(array $node): string
    {
        if ($node['type'] === 'text') {
            return $node['text'];
        }
        if ($node['type'] === 'hardBreak') {
            return "\n";
        }
        $separator = match ($node['type']) {
            'doc', 'blockquote', 'bulletList', 'orderedList', 'listItem', 'table', 'tableCell', 'tableHeader' => "\n",
            'tableRow' => "\t",
            default => '',
        };

        return implode($separator, array_map(fn ($child) => $this->plain($child), $node['content'] ?? []));
    }

    /** @param array<string,mixed> $node */
    private function html(array $node, string $target): string
    {
        $type = $node['type'];
        $attrs = $node['attrs'] ?? [];
        if ($type === 'text') {
            $text = str_replace(["\r\n", "\r", "\n"], '<br>', self::escape($node['text']));
            foreach (array_reverse($node['marks'] ?? []) as $mark) {
                $text = match ($mark['type']) {
                    'bold' => '<strong>'.$text.'</strong>',
                    'italic' => '<em>'.$text.'</em>',
                    'underline' => '<u>'.$text.'</u>',
                    'link' => '<a href="'.self::escape($mark['attrs']['href']).'" rel="noopener noreferrer">'.$text.'</a>',
                    default => throw new RichTextFailure('rich_text_mark_type'),
                };
            }

            return $text;
        }
        $children = implode('', array_map(fn ($child) => $this->html($child, $target), $node['content'] ?? []));
        $alignment = isset($attrs['textAlign']) ? ' style="text-align:'.$attrs['textAlign'].'"' : '';
        $tag = match ($type) {
            'paragraph' => 'p', 'heading' => 'h'.$attrs['level'], 'bulletList' => 'ul', 'orderedList' => 'ol', 'listItem' => 'li', 'blockquote' => 'blockquote', 'tableRow' => 'tr', 'tableCell' => 'td', 'tableHeader' => 'th', default => '',
        };

        return match ($type) {
            'doc' => $children,
            'hardBreak' => '<br>',
            'horizontalRule' => '<hr>',
            'table' => '<table'.($target === 'email' ? ' border="1" cellpadding="6" cellspacing="0"' : '').'><tbody>'.$children.'</tbody></table>',
            'paragraph', 'heading' => '<'.$tag.$alignment.'>'.($children === '' ? '<br>' : $children).'</'.$tag.'>',
            'orderedList' => '<ol'.(isset($attrs['start']) ? ' start="'.$attrs['start'].'"' : '').'>'.$children.'</ol>',
            'tableCell', 'tableHeader' => '<'.$tag.' colspan="'.$attrs['colspan'].'" rowspan="'.$attrs['rowspan'].'">'.$children.'</'.$tag.'>',
            default => '<'.$tag.'>'.$children.'</'.$tag.'>',
        };
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }

    /**
     * @param  array<mixed>  $value
     * @param  list<string>  $allowed
     */
    private static function keys(array $value, array $allowed): void
    {
        self::require(array_diff(array_keys($value), $allowed) === [], 'unknown_fields');
    }

    private static function require(bool $condition, string $reason): void
    {
        if (! $condition) {
            throw new RichTextFailure('rich_text_'.$reason);
        }
    }
}
