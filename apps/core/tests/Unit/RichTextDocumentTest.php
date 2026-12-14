<?php

namespace Tests\Unit;

use Kampilo\Contracts\RichText\RichTextDocument;
use Kampilo\Contracts\RichText\RichTextFailure;
use Kampilo\Contracts\RichText\RichTextLimits;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RichTextDocumentTest extends TestCase
{
    private function envelope(array $content): array
    {
        return ['content' => ['type' => 'doc', 'content' => $content], 'schemaVersion' => 1];
    }

    public function test_plain_conversion_preserves_unicode_accents_and_all_line_endings(): void
    {
        $document = RichTextDocument::fromPlainText("één\r\ntwee\r三\n\n");
        $this->assertSame("één\ntwee\n三\n\n", $document->toPlainText());
        $this->assertSame($document->toEnvelope(), RichTextDocument::fromEnvelope(json_decode(json_encode($document->toEnvelope(), JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR))->toEnvelope());
        $this->assertSame('<p>één</p><p>twee</p><p>三</p><p><br></p><p><br></p>', $document->toHtml());
        $this->assertSame(['content' => ['type' => 'doc', 'content' => [['type' => 'paragraph']]], 'schemaVersion' => 1], RichTextDocument::fromPlainText('')->toEnvelope());
        $this->assertSame('', RichTextDocument::fromPlainText('')->toPlainText());
        $this->assertSame(RichTextDocument::fromPlainText('')->toEnvelope(), RichTextDocument::fromEnvelope($this->envelope([]))->toEnvelope());
    }

    public function test_basic_marks_lists_and_breaks_render_without_raw_html_or_css(): void
    {
        $document = RichTextDocument::fromEnvelope($this->envelope([
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => '<script>"&</script>', 'marks' => [['type' => 'bold'], ['type' => 'italic'], ['type' => 'underline']]], ['type' => 'hardBreak'], ['type' => 'text', 'text' => 'Veilig', 'marks' => [['type' => 'link', 'attrs' => ['href' => 'https://example.test/?a=1&b=2']]]]]],
            ['type' => 'orderedList', 'attrs' => ['start' => 2], 'content' => [['type' => 'listItem', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'lijst']]]]]]],
        ]));
        $html = $document->toHtml();
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('<strong><em><u>&lt;script&gt;&quot;&amp;&lt;/script&gt;</u></em></strong>', $html);
        $this->assertStringContainsString('href="https://example.test/?a=1&amp;b=2" rel="noopener noreferrer"', $html);
        $this->assertStringContainsString('<ol start="2"><li>', $html);
        $this->assertSame('<script>"&</script>'."\nVeilig\nlijst", $document->toPlainText());
    }

    public function test_standard_and_advanced_profiles_use_bounded_heading_alignment_quote_and_table_schema(): void
    {
        $content = [
            ['type' => 'heading', 'attrs' => ['level' => 2, 'textAlign' => 'center'], 'content' => [['type' => 'text', 'text' => 'Titel']]],
            ['type' => 'blockquote', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Citaat']]]]],
            ['type' => 'horizontalRule'],
            ['type' => 'table', 'content' => [['type' => 'tableRow', 'content' => [
                ['type' => 'tableHeader', 'attrs' => ['colspan' => 1, 'rowspan' => 1, 'colwidth' => [120]], 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'A']]]]],
                ['type' => 'tableCell', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'B']]]]],
            ]]]],
        ];
        foreach (['standard', 'advanced'] as $profile) {
            $document = RichTextDocument::fromEnvelope($this->envelope($content), $profile);
            $this->assertSame("Titel\nCitaat\n\nA\tB", $document->toPlainText());
            $this->assertStringContainsString('<h2 style="text-align:center">Titel</h2>', $document->toHtml());
            $this->assertStringContainsString('<table border="1" cellpadding="6" cellspacing="0">', $document->toHtml('email'));
            $this->assertSame($document->toHtml(), $document->toHtml('pdf'));
        }
        $this->expectException(RichTextFailure::class);
        RichTextDocument::fromEnvelope($this->envelope($content), 'basic');
    }

    public static function dangerousUrls(): array
    {
        $syntheticUserInfo = 'synthetic-user'.':'.'synthetic-password';

        return array_map(fn ($url) => [$url], ['javascript:alert(1)', 'data:text/html,<script>', 'vbscript:msgbox(1)', 'file:///secret', '//example.test', '/internal', 'https://'.$syntheticUserInfo.'@example.test', "https://example.test/\n", 'https://example.test/%0a', 'https://example.test\\evil', 'mailto:person@example.test?body=secret', 'https:example.test']);
    }

    #[DataProvider('dangerousUrls')]
    public function test_dangerous_urls_are_rejected_server_side(string $url): void
    {
        $this->expectException(RichTextFailure::class);
        RichTextDocument::fromEnvelope($this->envelope([['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'link', 'marks' => [['type' => 'link', 'attrs' => ['href' => $url]]]]]]]));
    }

    public static function unknownStructures(): array
    {
        return [
            [[['type' => 'script', 'text' => 'alert(1)']]],
            [[['type' => 'image', 'attrs' => ['src' => 'https://example.test/image.png']]]],
            [[['type' => 'codeBlock', 'content' => [['type' => 'text', 'text' => 'code']]]]],
            [[['type' => 'paragraph', 'attrs' => ['style' => 'background:url(javascript:alert(1))']]]],
            [[['type' => 'paragraph', 'attrs' => ['onclick' => 'alert(1)']]]],
            [[['type' => 'paragraph', 'attrs' => ['textAlign' => 'left;color:red']]]],
            [[['type' => 'heading', 'attrs' => ['level' => 1]]]],
            [[['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'X', 'marks' => [['type' => 'link', 'attrs' => ['href' => 'https://example.test', 'target' => '_blank']]]]]]]],
            [[['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'X', 'marks' => [['type' => 'bold', 'attrs' => ['class' => 'unsafe']]]]]]]],
            [[['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'X', 'marks' => [['type' => 'bold'], ['type' => 'bold']]]]]]],
        ];
    }

    #[DataProvider('unknownStructures')]
    public function test_unknown_nodes_marks_and_attributes_fail_closed_for_all_profiles(array $blocks): void
    {
        $this->expectException(RichTextFailure::class);
        RichTextDocument::fromEnvelope($this->envelope($blocks), 'advanced');
    }

    public function test_version_and_envelope_fields_are_not_client_extensible(): void
    {
        foreach ([['schemaVersion' => 2], ['profile' => 'advanced'], ['html' => '<b>raw</b>']] as $extra) {
            try {
                RichTextDocument::fromEnvelope(array_replace($this->envelope([['type' => 'paragraph']]), $extra));
                $this->fail('Version/unknown field must fail');
            } catch (RichTextFailure $error) {
                $this->assertStringStartsWith('rich_text_', $error->getMessage());
            }
        }
    }

    public function test_configurable_byte_text_node_and_depth_limits_reject_oversize_documents(): void
    {
        foreach ([new RichTextLimits(maxBytes: 50), new RichTextLimits(maxTextCharacters: 2), new RichTextLimits(maxNodes: 2), new RichTextLimits(maxDepth: 1)] as $limits) {
            try {
                RichTextDocument::fromPlainText('ééé', 'basic', $limits);
                $this->fail('Configured limit must fail');
            } catch (RichTextFailure $error) {
                $this->assertStringStartsWith('rich_text_', $error->getMessage());
            }
        }
        $this->assertSame(50000, mb_strlen(RichTextDocument::fromPlainText(str_repeat('é', 50000))->toPlainText()));
        $this->expectException(RichTextFailure::class);
        RichTextDocument::fromPlainText(str_repeat('x', 50001));
    }

    public function test_malformed_table_grids_spans_and_column_widths_are_rejected(): void
    {
        $cell = ['type' => 'tableCell', 'content' => [['type' => 'paragraph']]];
        $tables = [
            [['type' => 'tableRow', 'content' => [$cell, $cell]], ['type' => 'tableRow', 'content' => [$cell]]],
            [['type' => 'tableRow', 'content' => [array_replace($cell, ['attrs' => ['rowspan' => 2]])]]],
            [['type' => 'tableRow', 'content' => [array_replace($cell, ['attrs' => ['colspan' => 21]])]]],
            [['type' => 'tableRow', 'content' => [array_replace($cell, ['attrs' => ['colspan' => 2, 'colwidth' => [100]]])]]],
            [['type' => 'tableRow', 'content' => [array_replace($cell, ['attrs' => ['colwidth' => ['100px']]])]]],
        ];
        foreach ($tables as $rows) {
            try {
                RichTextDocument::fromEnvelope($this->envelope([['type' => 'table', 'content' => $rows]]), 'standard');
                $this->fail('Invalid grid must fail');
            } catch (RichTextFailure $error) {
                $this->assertStringStartsWith('rich_text_', $error->getMessage());
            }
        }
    }

    public function test_merged_table_cells_cover_empty_rows_without_overlapping(): void
    {
        $document = RichTextDocument::fromEnvelope($this->envelope([['type' => 'table', 'content' => [
            ['type' => 'tableRow', 'content' => [['type' => 'tableCell', 'attrs' => ['colspan' => 2, 'rowspan' => 2], 'content' => [['type' => 'paragraph']]]]],
            ['type' => 'tableRow', 'content' => []],
        ]]]), 'advanced');
        $this->assertStringContainsString('colspan="2" rowspan="2"', $document->toHtml());
        $this->assertStringContainsString('<tr></tr>', $document->toHtml());
    }
}
