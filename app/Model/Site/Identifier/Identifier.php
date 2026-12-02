<?php

namespace Vici\Model\Site\Identifier;

use Vici\Identifiers\IdentifierType;

class Identifier
{
    public string $uri;
    public string $namespace;
    public string $prefix;

    /** Canonical id value (e.g. 'Q1636859', 'battle=actium-31-bce'). */
    public string $value = '';

    /** The identifier type as configured in extid_types (IDENTIFIERS.md). */
    public ?IdentifierType $type = null;

    public function getQname(): string
    {
        if ($this->type !== null && $this->value !== '') {
            return $this->type->notation($this->value);
        }
        if (empty($this->prefix)) {
            return $this->uri;
        }
        return $this->prefix . ':' . $this->getLocalValue();
    } 

    public function getLocalValue(): string
    {
        if ($this->value !== '') {
            return $this->value;
        }
        if (empty($this->namespace)) {
            return $this->uri;
        }
        return (strpos($this->uri, $this->namespace) === 0)
            ? substr($this->uri, strlen($this->namespace))
            : $this->uri;
    }
}
