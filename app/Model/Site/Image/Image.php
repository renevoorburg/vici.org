<?php

namespace Vici\Model\Site\Image;

use Vici\Model\User\User;
use Vici\Model\License\License;
use Vici\Model\Site\SiteCollection;

class Image
{
    public int $id;
    public string $title;
    public string $description;
    public string $language;
    public string $filepath;
    public bool $isPublished = true;
    public ?User $uploader = null;
    public bool $isOwnWork = false;
    public string $source;
    public string $creator;
    public string $attribution = '';
    public ?License $license = null;
    public string $dateAdded;
    public int $width;
    public int $height;
    public string $md5sum;
    public SiteCollection $sites;

    public function getCreator(): string
    {
        return $this->isOwnWork ? ($this->uploader?->getRealName() ?? '') : $this->creator;
    }

    public function getFilename(): string
    {
        return basename($this->filepath);
    }

    public function getSafeSource(): string
    {
        return preg_match('#^https?://#i', $this->source) ? $this->source : '';
    }

    /**
     * Fixed lightbox size: always 1600px wide. One URL shape keeps
     * the image server's cache whitelist trivial; upscaling a smaller
     * original is harmless once the resize is cached.
     *
     * @return array{0: int, 1: int} [width, height]
     */
    public function lightboxSize(): array
    {
        return [1600, $this->width > 0 ? (int)round($this->height * 1600 / $this->width) : 900];
    }

}
