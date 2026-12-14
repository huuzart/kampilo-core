<?php

namespace App\Identity\Access;

use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Kampilo\Contracts\RichText\RichTextDocument;
use Kampilo\Contracts\RichText\RichTextFailure;
use Kampilo\Contracts\RichText\RichTextLimits;
use stdClass;

/** The existing group resource selects the standard schema; clients cannot expand it. */
final class GroupRichText
{
    /**
     * @param  array<string,mixed>  $input
     * @return array<string,mixed>
     */
    public static function values(array $input): array
    {
        if (! array_key_exists('descriptionRichText', $input)) {
            return [];
        }
        if ($input['descriptionRichText'] === null) {
            return ['description_rich_text' => null, 'description_rich_text_text' => null, 'description_rich_text_schema_version' => null];
        }
        $document = self::validate($input['descriptionRichText']);

        return ['description_rich_text' => json_encode($document->toEnvelope()['content'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 'description_rich_text_text' => $document->toPlainText(), 'description_rich_text_schema_version' => RichTextDocument::SCHEMA_VERSION];
    }

    public static function validate(mixed $value): RichTextDocument
    {
        try {
            if (! is_array($value)) {
                throw new RichTextFailure('rich_text_envelope');
            }

            return RichTextDocument::fromEnvelope($value, 'standard', self::limits());
        } catch (RichTextFailure $error) {
            Log::warning('rich_text.rejected', ['reason' => $error->getMessage(), 'resource' => 'core.group.description', 'schema_version' => RichTextDocument::SCHEMA_VERSION]);
            throw ValidationException::withMessages(['descriptionRichText' => 'De opgemaakte tekst is ongeldig of overschrijdt de toegestane inhoudslimieten.']);
        }
    }

    /** @return array{descriptionRichText:array<string,mixed>|null,descriptionRichTextText:string} */
    public static function project(stdClass $row): array
    {
        if (($row->description_rich_text ?? null) === null) {
            return ['descriptionRichText' => null, 'descriptionRichTextText' => ''];
        }
        try {
            $document = RichTextDocument::fromEnvelope(['content' => json_decode($row->description_rich_text, true, 512, JSON_THROW_ON_ERROR), 'schemaVersion' => (int) $row->description_rich_text_schema_version], 'standard', self::limits());
        } catch (\JsonException|RichTextFailure) {
            Log::error('rich_text.invalid_storage', ['resource' => 'core.group.description', 'schema_version' => RichTextDocument::SCHEMA_VERSION]);
            abort(409, 'stored_rich_text_invalid');
        }

        // Recompute derived output from validated JSON; stale derived columns are never trusted.
        return ['descriptionRichText' => $document->toEnvelope(), 'descriptionRichTextText' => $document->toPlainText()];
    }

    private static function limits(): RichTextLimits
    {
        return new RichTextLimits(
            maxBytes: (int) config('rich-text.max_bytes', 262144),
            maxDepth: (int) config('rich-text.max_depth', 20),
            maxNodes: (int) config('rich-text.max_nodes', 5000),
            maxTextCharacters: (int) config('rich-text.max_text_characters', 50000),
            maxTableRows: (int) config('rich-text.max_table_rows', 100),
            maxTableColumns: (int) config('rich-text.max_table_columns', 20),
        );
    }
}
