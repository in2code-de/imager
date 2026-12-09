<?php

declare(strict_types=1);

namespace In2code\Imager\Utility;

use In2code\Imager\Domain\Repository\SettingsRepository;
use In2code\Imager\Domain\Settings\SettingsDefinition;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class ConfigurationUtility
{
    public const DEFAULT_GEMINI_MODEL = 'gemini-3-pro-image:generateContent';
    public const ENVIRONMENT_API_KEY = 'GOOGLE_API_KEY';
    public const ENVIRONMENT_GEMINI_MODEL = 'GOOGLE_GEMINI_MODEL';
    public const GENERATES_IMAGES = true;
    public const ENVIRONMENT_PROMPT_PREFIX = 'IMAGER_PROMPT_PREFIX';

    private static ?SettingsDefinition $settingsDefinition = null;

    public static function getConfigurationByKey(string $key): string
    {
        return self::getSettingsDefinition()
            ->getSettingByKey($key)
            ->resolveValue(self::getModuleSettingByKey($key), self::getExtensionConfigurationByKey($key));
    }

    public static function getExtensionConfigurationByKey(string $key): string
    {
        $configuration = GeneralUtility::makeInstance(ExtensionConfiguration::class)->get('imager');
        return trim((string)($configuration[$key] ?? ''));
    }

    public static function getApiKey(): string
    {
        return self::getConfigurationByKey('apiKey');
    }

    public static function getModel(): string
    {
        return self::getConfigurationByKey('geminiModel');
    }

    protected static function getSettingsDefinition(): SettingsDefinition
    {
        self::$settingsDefinition ??= GeneralUtility::makeInstance(SettingsDefinition::class);
        return self::$settingsDefinition;
    }

    /**
     * Database may not be available (e.g. install tool), fall back to the extension configuration then
     */
    protected static function getModuleSettingByKey(string $key): ?string
    {
        try {
            $value = GeneralUtility::makeInstance(SettingsRepository::class)->findByKey($key);
        } catch (\Throwable) {
            $value = null;
        }
        return $value;
    }
}
