<?php

declare(strict_types=1);

namespace ClientMode;

/** The body of YOOtheme's `POST /page`: base64 JSON with the page id, its layout and a collision hash. */
final readonly class PageRequest
{
    private function __construct(
        public int $id,
        public mixed $content,
        private string $contentHash,
        private bool $overwrite,
    ) {}

    public static function decode(mixed $raw, mixed $overwrite = false): ?self
    {
        $page = is_string($raw) ? json_decode((string) base64_decode($raw, true)) : null;
        if (!is_object($page) || !is_numeric($page->id ?? null) || (int) $page->id < 1) {
            return null;
        }
        $hash = Typed::map($page->collision ?? null)['contentHash'] ?? '';

        return new self((int) $page->id, $page->content ?? null, is_string($hash) ? $hash : '', $overwrite === true);
    }

    /**
     * The whole body for YOOtheme's controller. Built from scratch, so nothing else the browser sent survives.
     * `overwrite` is the "Save" button of YOOtheme's "Page has been updated" dialog. It is safe for a client: the layout
     * was rebuilt from the newest version, so only released values are replaced.
     *
     * @return array{page: string, overwrite: bool}
     */
    public function body(object $layout): array
    {
        return [
            'page' => base64_encode((string) json_encode([
                'id' => $this->id,
                'content' => $layout,
                'collision' => ['contentHash' => $this->contentHash],
            ])),
            'overwrite' => $this->overwrite,
        ];
    }
}
