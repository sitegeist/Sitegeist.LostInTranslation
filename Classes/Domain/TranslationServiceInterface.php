<?php

declare(strict_types=1);

namespace Sitegeist\LostInTranslation\Domain;

interface TranslationServiceInterface
{
    /**
     * @param array<string,string> $texts
     * @param string $targetLanguage
     * @param string|null $sourceLanguage
     * @return array<string,string>
     */
    public function translate(array $texts, string $targetLanguage, ?string $sourceLanguage = null): array;

    /**
     * @param array<string,string> $texts
     * @param string $targetLanguage
     * @param string|null $sourceLanguage
     * @return array<string,string>
     * @throws TranslationFailedException
     */
    public function translateOrFail(array $texts, string $targetLanguage, ?string $sourceLanguage = null): array;

    public function getStatus(): ApiStatus;
}
