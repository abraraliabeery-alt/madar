<?php

namespace App\Integrations\Support;

/** One settings field of a provider: renders the form input, validates it, and says whether it is secret. */
final class Field
{
    public function __construct(
        public string $name,
        public string $labelAr,
        public string $labelEn,
        public string $type = 'text',          // text | password | email | url | number | select | checkbox
        public bool $secret = false,
        public bool $required = false,
        public array $rules = [],
        public array $options = [],             // select: value => label
        public mixed $default = null,
        public ?string $help = null,
    ) {
    }

    public static function text(string $name, string $ar, string $en): self
    {
        return new self($name, $ar, $en);
    }

    public static function secret(string $name, string $ar, string $en): self
    {
        return new self($name, $ar, $en, 'password', true);
    }

    public function required(bool $required = true): self
    {
        $this->required = $required;

        return $this;
    }

    public function type(string $type): self
    {
        $this->type = $type;

        return $this;
    }

    public function rules(array $rules): self
    {
        $this->rules = $rules;

        return $this;
    }

    public function options(array $options): self
    {
        $this->options = $options;
        $this->type = 'select';

        return $this;
    }

    public function default(mixed $value): self
    {
        $this->default = $value;

        return $this;
    }

    public function help(string $help): self
    {
        $this->help = $help;

        return $this;
    }

    public function label(): string
    {
        return app()->getLocale() === 'ar' ? $this->labelAr : $this->labelEn;
    }

    /**
     * Validation rules. A secret left blank keeps the stored value, so it is only
     * required when nothing is stored yet.
     */
    public function validationRules(bool $hasStoredSecret = false): array
    {
        $base = match ($this->type) {
            'email' => ['email'],
            'url' => ['url'],
            'number' => ['numeric'],
            'checkbox' => ['boolean'],
            'select' => ['in:' . implode(',', array_keys($this->options))],
            default => ['string', 'max:2000'],
        };
        $presence = ($this->required && !($this->secret && $hasStoredSecret)) ? ['required'] : ['nullable'];

        return array_merge($presence, $base, $this->rules);
    }
}
