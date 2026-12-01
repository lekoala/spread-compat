<?php

declare(strict_types=1);

namespace LeKoala\SpreadCompat\Xlsx;

use LeKoala\SpreadCompat\SpreadInterface;
use LeKoala\SpreadCompat\Common\Configure;
use LeKoala\SpreadCompat\Common\CanonicalValues;
use LeKoala\SpreadCompat\Common\ReadWriteString;

abstract class XlsxAdapter implements SpreadInterface
{
    use Configure;
    use ReadWriteString;
    use CanonicalValues;

    public bool $assoc = false;
    public ?string $creator = null;
    public ?string $title = null;
    public ?string $subject = null;
    public ?string $keywords = null;
    public ?string $description = null;
    public ?string $category = null;
    public ?string $language = null;
    public bool $stream = true;
    public ?string $tempPath = null;
    public ?string $autofilter = null;
    public ?string $freezePane = null;
    /** @var array<string, string> */
    public array $columnFormats = [];
    public bool $forceText = false;
    /**
     * @var string[]
     */
    public array $headers = [];
}
