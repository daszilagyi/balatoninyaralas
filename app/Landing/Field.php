<?php

namespace App\Landing;

/**
 * Egy blokkmező leírása: típus, magyar név, kötelezőség, hosszkorlát.
 * Ebből készül a validáció, a teljesség-ellenőrzés és (később) a `szabalyok` séma.
 */
final readonly class Field
{
    /** Egysoros sima szöveg (HTML nélkül). */
    public const Text = 'text';

    /** Többsoros sima szöveg (a sortörés megmarad). */
    public const Textarea = 'textarea';

    /** Szűk formázott szöveg: <strong>, <em>, <br>, https-link. */
    public const Rich = 'rich';

    /** Elemek listája, elemenként saját mezőkkel. */
    public const List = 'list';

    /** Választás előre adott értékek közül. */
    public const Choice = 'choice';

    /** Gomb célja: „#blokktípus” (horgony az oldalon) vagy https-cím az engedélylistáról. */
    public const Link = 'link';

    public const Toggle = 'toggle';

    /** Gépi azonosító (kvízkérdés, válaszlehetőség): kisbetű, szám, aláhúzás. */
    public const Key = 'key';

    /** Egész szám a [min, max] tartományban (a max mezőben a felső határ). */
    public const Number = 'number';

    /** Kép a médiatárból (az azonosítója); az alt szöveg a képnél, nyelvenként. */
    public const Image = 'image';

    /** Több választás előre adott értékek közül (címkék): értékek listája, ismétlés nélkül. */
    public const Choices = 'choices';

    /** Gépi azonosítók listája (pl. kvízválaszok vagy katalógustételek kulcsai). */
    public const Keys = 'keys';

    /**
     * @param  list<string>  $options  Choice: a megengedett értékek.
     * @param  array<string, Field>  $item  List: egy elem mezői.
     */
    public function __construct(
        public string $type,
        public string $label,
        public bool $required = false,
        public ?int $max = null,
        public array $options = [],
        public array $item = [],
        public int $minItems = 0,
        public int $maxItems = 0,
        public mixed $default = null,
    ) {}

    public static function text(string $label, int $max, bool $required = false): self
    {
        return new self(self::Text, $label, $required, $max);
    }

    public static function textarea(string $label, int $max, bool $required = false): self
    {
        return new self(self::Textarea, $label, $required, $max);
    }

    public static function rich(string $label, int $max, bool $required = false): self
    {
        return new self(self::Rich, $label, $required, $max);
    }

    /**
     * @param  array<string, Field>  $item
     */
    public static function list(string $label, array $item, int $maxItems, int $minItems = 0): self
    {
        return new self(self::List, $label, $minItems > 0, item: $item, minItems: $minItems, maxItems: $maxItems);
    }

    /**
     * @param  list<string>  $options
     */
    public static function choice(string $label, array $options, ?string $default = null): self
    {
        return new self(self::Choice, $label, options: $options, default: $default);
    }

    /**
     * @param  list<string>  $options
     */
    public static function choices(string $label, array $options, bool $required = false): self
    {
        return new self(self::Choices, $label, $required, options: $options, maxItems: count($options));
    }

    public static function keys(string $label, int $maxItems, bool $required = false): self
    {
        return new self(self::Keys, $label, $required, maxItems: $maxItems);
    }

    public static function link(string $label, bool $required = false): self
    {
        return new self(self::Link, $label, $required);
    }

    public static function toggle(string $label, bool $default = false): self
    {
        return new self(self::Toggle, $label, default: $default);
    }

    public static function key(string $label): self
    {
        return new self(self::Key, $label, true, 40);
    }

    public static function number(string $label, int $min, int $max, ?int $default = null, bool $required = false): self
    {
        return new self(self::Number, $label, $required, max: $max, minItems: $min, default: $default);
    }

    public static function image(string $label, bool $required = false): self
    {
        return new self(self::Image, $label, $required);
    }

    public function isEmpty(mixed $value): bool
    {
        return match ($this->type) {
            self::List, self::Choices, self::Keys => ! is_array($value) || $value === [],
            self::Toggle => false,
            self::Number, self::Image => ! is_int($value),
            self::Rich => trim(html_entity_decode(strip_tags((string) (is_string($value) ? $value : '')))) === '',
            default => ! is_string($value) || trim($value) === '',
        };
    }

    /**
     * A mező leírása a `szabalyok` sémához.
     *
     * @return array<string, mixed>
     */
    public function describe(): array
    {
        return array_filter([
            'type' => $this->type,
            'label' => $this->label,
            'required' => $this->required ?: null,
            'max' => $this->max,
            'options' => $this->options ?: null,
            'min' => $this->type === self::Number ? $this->minItems : null,
            'min_items' => $this->type === self::List && $this->minItems ? $this->minItems : null,
            'max_items' => $this->maxItems ?: null,
            'default' => $this->default,
            'item' => $this->item ? array_map(fn (Field $field) => $field->describe(), $this->item) : null,
        ], fn ($value) => $value !== null);
    }
}
