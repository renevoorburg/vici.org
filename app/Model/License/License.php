<?php

namespace Vici\Model\License;

class License
{
    public int $id;
    public string $name;
    public string $shortName;
    public ?string $uri;
    public bool $isUserSelectable;

    /** CC0 and public domain works may be used without naming the creator. */
    public function requiresCreator(): bool
    {
        return !str_contains($this->uri ?? '', '/publicdomain/');
    }
}