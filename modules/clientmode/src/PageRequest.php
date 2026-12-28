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
    ) {}

    public static function decode(mixed $raw): ?self
    {
        $page = is_string($raw) ? json_decode((string) base64_decode($raw, true)) : null;
        if (!is_object($page) || !is_numeric($page->id ?? null) || (int) $page->id < 1) {
            return null;
        }
        $hash = $page->collision->contentHash ?? '';

        return new self((int) $page->id, $page->content ?? null, is_string($hash) ? $hash : '');
    }

    /**
     * The whole body for YOOtheme's controller. Built from scratch, so nothing else the browser sent survives;
     * `overwrite` stays off: a client never replaces a newer version.
     *
     * @return array{page: string, overwrite: false}
     */
    public function body(object $layout): array
    {
        return [
            'page' => base64_encode((string) json_encode([
                'id' => $this->id,
                'content' => $layout,
                'collision' => ['contentHash' => $this->contentHash],
            ])),
            'overwrite' => false,
        ];
    }
}
