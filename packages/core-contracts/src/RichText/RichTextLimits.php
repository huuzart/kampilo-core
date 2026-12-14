<?php

namespace Kampilo\Contracts\RichText;

final readonly class RichTextLimits
{
    public function __construct(
        public int $maxBytes = 262144,
        public int $maxDepth = 20,
        public int $maxNodes = 5000,
        public int $maxTextCharacters = 50000,
        public int $maxTableRows = 100,
        public int $maxTableColumns = 20,
    ) {
        $ceilings = ['maxBytes' => 1048576, 'maxDepth' => 50, 'maxNodes' => 20000, 'maxTextCharacters' => 200000, 'maxTableRows' => 200, 'maxTableColumns' => 50];
        foreach (get_object_vars($this) as $name => $value) {
            if ($value < 1 || $value > $ceilings[$name]) {
                throw new RichTextFailure('rich_text_invalid_limits');
            }
        }
    }
}
