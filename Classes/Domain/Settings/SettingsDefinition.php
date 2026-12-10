<?php

declare(strict_types=1);

namespace In2code\Imager\Domain\Settings;

use In2code\Imager\Domain\Model\Setting;
use In2code\Imager\Domain\Model\SettingAccess;
use In2code\Imager\Utility\ConfigurationUtility;

class SettingsDefinition
{
    /**
     * @var array<string, Setting>
     */
    private array $settings = [];

    public function getSettingByKey(string $key): Setting
    {
        return $this->getSettings()[$key] ?? new Setting($key);
    }

    /**
     * @return string[]
     */
    public function getKeysUnsupportedByModel(): array
    {
        return ConfigurationUtility::getProviderClass()::getUnsupportedSettings(ConfigurationUtility::getModel());
    }

    /**
     * @return array<string, Setting>
     */
    public function getSettings(): array
    {
        if ($this->settings === []) {
            $this->settings = $this->buildSettings();
        }
        return $this->settings;
    }

    /**
     * @return array<string, Setting>
     */
    protected function buildSettings(): array
    {
        $provider = ConfigurationUtility::getProviderClass();
        return [
            'apiKey' => new Setting(
                key: 'apiKey',
                type: Setting::TYPE_PASSWORD,
                environmentVariable: $provider::getApiKeyEnvironmentVariable(),
                access: SettingAccess::Admin,
            ),
            'geminiModel' => new Setting(
                key: 'geminiModel',
                type: Setting::TYPE_MODEL,
                default: $provider::getDefaultModel(),
                environmentVariable: $provider::getModelEnvironmentVariable(),
                access: SettingAccess::Admin,
            ),
            'promptPrefix' => new Setting(
                key: 'promptPrefix',
                type: Setting::TYPE_TEXTAREA,
                environmentVariable: ConfigurationUtility::ENVIRONMENT_PROMPT_PREFIX,
                access: SettingAccess::Admin,
            ),
            'promptPlaceholder' => new Setting(
                key: 'promptPlaceholder',
                type: Setting::TYPE_LABEL,
            ),
            'promptValue' => new Setting(
                key: 'promptValue',
                type: Setting::TYPE_LABEL,
            ),
            'combinedIdentifier' => new Setting(
                key: 'combinedIdentifier',
                default: '1:/_imager/',
                access: SettingAccess::Admin,
            ),
            'aspectRatio' => new Setting(
                key: 'aspectRatio',
                type: Setting::TYPE_SELECT,
                default: '16:9',
                options: ['1:1', '2:3', '3:2', '3:4', '4:3', '4:5', '5:4', '9:16', '16:9', '21:9'],
            ),
        ];
    }
}
