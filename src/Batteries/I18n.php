<?php
declare(strict_types=1);

namespace DjongPHP\Batteries;

/**
 * Multi-locale i18n translator with `{var}` interpolation and `Accept-Language` resolution.
 */
final class I18n
{
    /** @param array<string, array<string, string>> $messages */
    public function __construct(
        private readonly string $defaultLocale = 'en',
        private array $messages = [],
    ) {}

    /** @param array<string, string> $catalog */
    public function add(string $locale, array $catalog): void
    {
        $this->messages[$locale] = array_merge($this->messages[$locale] ?? [], $catalog);
    }

    /**
     * Resolves the best matching locale from an optional query parameter or `Accept-Language` header.
     */
    public function resolveLocale(?string $queryLang = null, ?string $acceptLanguage = null): string
    {
        if ($queryLang && isset($this->messages[$queryLang])) return $queryLang;
        if ($acceptLanguage) {
            foreach (explode(',', $acceptLanguage) as $part) {
                $code = strtolower(trim(explode(';', $part)[0]));
                $short = explode('-', $code)[0];
                if (isset($this->messages[$code])) return $code;
                if (isset($this->messages[$short])) return $short;
            }
        }
        return $this->defaultLocale;
    }

    /** @param array<string, scalar> $params */
    public function t(string $key, ?string $locale = null, array $params = []): string
    {
        $loc = $locale ?? $this->defaultLocale;
        $tpl = $this->messages[$loc][$key] ?? $this->messages[$this->defaultLocale][$key] ?? $key;
        foreach ($params as $k => $v) {
            $tpl = str_replace('{' . $k . '}', (string) $v, $tpl);
        }
        return $tpl;
    }
}
