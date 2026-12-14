<?php

namespace Kampilo\Contracts\RichText;

use InvalidArgumentException;

/** Rejections contain a fixed reason and never document contents. */
final class RichTextFailure extends InvalidArgumentException {}
