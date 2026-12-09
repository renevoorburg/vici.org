<?php declare(strict_types=1);

namespace Vici\Identifiers;

/**
 * One external identifier type: a row from extid_types. All behaviour
 * (patterns, URI derivation, short notation) is data — see IDENTIFIERS.md.
 * The pattern payload mirrors the legacy AbstractNormalizer rule arrays:
 * each *_rules list holds [regex, replacement] pairs, first match wins.
 */
class IdentifierType
{
    public const STATUS_INPUT    = 'input';    // invoerbaar (dropdown)
    public const STATUS_DISPLAY  = 'display';  // alleen-weergave (erfenis)
    public const STATUS_INACTIVE = 'inactive';

    public int $id;
    public string $key;             // tag prefix, perspective key, unique
    public string $label;
    public array $patterns;         // decoded ext_patterns JSON
    public ?string $example;
    public ?string $notation;       // '{id}' placeholder → short display; null → 'key:id'
    public ?string $uriTemplate;    // '{id}' placeholder → canonical URI; null → id_to_url rules
    public ?string $rdfPredicate;
    public string $status;
    public int $sort;

    public static function fromRow(array $row): self
    {
        $type = new self();
        $type->id           = (int)$row['ext_id'];
        $type->key          = $row['ext_key'];
        $type->label        = $row['ext_label'];
        $type->patterns     = $row['ext_patterns'] ? (json_decode($row['ext_patterns'], true) ?: []) : [];
        $type->example      = $row['ext_example'];
        $type->notation     = $row['ext_notation'] ?? null;
        $type->uriTemplate  = $row['ext_uri_template'];
        $type->rdfPredicate = $row['ext_rdf_predicate'];
        $type->status       = $row['ext_status'];
        $type->sort         = (int)$row['ext_sort'];
        return $type;
    }

    public function isInputable(): bool
    {
        return $this->status === self::STATUS_INPUT;
    }

    public function isDisplayable(): bool
    {
        return $this->status !== self::STATUS_INACTIVE;
    }

    private function rules(string $name): array
    {
        $rules = $this->patterns[$name] ?? [];
        return is_array($rules) ? $rules : [];
    }

    private function match(string $pattern, string $source): bool
    {
        return $pattern !== '' && preg_match($pattern, $source) > 0;
    }

    /**
     * Same first-match algorithm as the legacy AbstractNormalizer: a rule
     * list is either a flat [pattern, replacement] pair or a list of pairs;
     * the first regex that changes the source wins.
     */
    private function transform(array $rules, string $source): string
    {
        if ($rules === []) {
            return '';
        }
        $count = 0;
        if (count($rules) === count($rules, COUNT_RECURSIVE)) {
            $ret = @preg_replace($rules[0], $rules[1], $source, -1, $count);
            return $count > 0 ? (string)$ret : '';
        }
        foreach ($rules as $rule) {
            $count = 0;
            $ret = @preg_replace($rule[0], $rule[1], $source, -1, $count);
            if ($count > 0) {
                return (string)$ret;
            }
        }
        return '';
    }

    public function isValidUrl(string $url): bool
    {
        return $this->match($this->patterns['valid_url'] ?? '', $url);
    }

    public function isValidTag(string $tag): bool
    {
        return $this->match($this->patterns['valid_tag'] ?? '', $tag);
    }

    public function isValidId(string $id): bool
    {
        return $this->match($this->patterns['valid_id'] ?? '', $id);
    }

    private function urlToTag(string $url): string
    {
        $tag = $this->transform($this->rules('url_to_tag'), $url);
        return $this->isValidTag($tag) ? $tag : '';
    }

    private function tagToUrl(string $tag): string
    {
        $url = $this->transform($this->rules('tag_to_url'), $tag);
        return $this->isValidUrl($url) ? $url : '';
    }

    private function urlToId(string $url): string
    {
        return $this->transform($this->rules('url_to_id'), $url);
    }

    private function idToUrl(string $id): string
    {
        return $this->isValidId($id) ? $this->transform($this->rules('id_to_url'), $id) : '';
    }

    private function tagToId(string $tag): string
    {
        $id = $this->transform($this->rules('tag_to_id'), $tag);
        if ($id === '') {
            $id = $this->urlToId($this->tagToUrl($tag));
        }
        return $id;
    }

    /**
     * Classify one pasted fragment (tag, URL, or bare id) against this type.
     * Returns ['id' => canonical id, 'url' => canonical URI] or null.
     * Any URL form valid_url accepts is reduced to the id; the returned
     * URI is always the canonical one (see uri()).
     */
    public function recognize(string $input): ?array
    {
        $input = trim($input);
        if ($input === '') {
            return null;
        }
        $id = '';
        if ($this->isValidTag($input)) {
            $id = $this->tagToId($input);
        } elseif ($this->isValidUrl($input)) {
            $url = $this->tagToUrl($this->urlToTag($input));
            $id = $url !== '' ? $this->urlToId($url) : '';
        } elseif ($this->isValidId($input)) {
            $id = $input;
        }
        return $id !== '' ? ['id' => $id, 'url' => $this->uri($id)] : null;
    }

    /** Tag notation for a stored id: 'pleiades:12345'. */
    public function tag(string $id): string
    {
        return $this->key . ':' . $id;
    }

    /**
     * Short display form: ext_notation template, or 'key:id'. An optional
     * 'id_display' rule list reshapes a normalized stored id first
     * (AE stores '2011_123' but displays '2011, 123').
     */
    public function notation(string $id): string
    {
        $display = $this->transform($this->rules('id_display'), $id);
        if ($display !== '') {
            $id = $display;
        }
        if ($this->notation !== null && $this->notation !== '') {
            return str_replace('{id}', $id, $this->notation);
        }
        return $this->key . ':' . $id;
    }

    /**
     * The one canonical URI for a stored id, used everywhere (links,
     * JSON-LD sameAs, RDF, perspective markers): the uri_template if
     * configured, else the id_to_url rules; null for types without any URI
     * (corpus numbers).
     */
    public function uri(string $id): ?string
    {
        if ($this->uriTemplate !== null && $this->uriTemplate !== '') {
            return str_replace('{id}', $id, $this->uriTemplate);
        }
        $url = $this->idToUrl($id);
        return $url !== '' ? $url : null;
    }

    /**
     * HTML input pattern for the /edit field. A 'html_pattern' key in the
     * patterns JSON overrides the default (derived from valid_id) — useful
     * when the field should accept friendlier forms than the stored id.
     */
    public function htmlPattern(): string
    {
        $regex = $this->patterns['html_pattern'] ?? ($this->patterns['valid_id'] ?? '');
        // strip the delimiters + flags, anchor as full match
        if (is_string($regex) && preg_match('/^(.)(.*)\1[a-zA-Z]*$/s', $regex, $m)) {
            return $m[2];
        }
        return '.*';
    }
}
