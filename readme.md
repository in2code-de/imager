# Imager - AI generated images in TYPO3 with Google Gemini (Nano Banana)

## Table of Contents

- [Introduction](#introduction)
- [Google Gemini with Nano Banana](#google-gemini-with-nano-banana)
- [Installation](#installation)
- [Extendability](#extendability)
- [Custom LLM Integration](#custom-llm-integration-like-dall-e-stable-diffusion-midjourney-etc)
- [Changelog and breaking changes](#changelog-and-breaking-changes)
- [Contribution with ddev](#contribution-with-ddev)

## Introduction

This allows editors to generate AI-generated images directly in the TYPO3 backend. 
This works using Google Gemini (with Nano Banana).

Example photo from Gemini:
![documentation_exampleimage1.png](Documentation/Images/documentation_exampleimage1.png)

Example backend integration:
![documentation_backend_textmedia.png](Documentation/Images/documentation_backend_textmedia.png)

Example graphic in frontend:
![documentation_frontend.png](Documentation/Images/documentation_frontend.png)

## Google Gemini with Nano Banana

- To use the extension, you need a **Google Gemini API** key. You can register for one
    at https://aistudio.google.com/app/api-keys.
- Look at https://ai.google.dev/gemini-api/docs/image-generation?hl=de#rest_22 for example prompts and to learn
    more about the power of Gemini image creation
- Alternatively, you can implement your own LLM provider (see [Custom LLM Integration](#custom-llm-integration-like-dall-e-stable-diffusion-midjourney-etc) below).

## Installation

```
composer req in2code/imager
```

After that, you have to set some initial configuration in Extension Manager configuration:

| Title              | Default value                                                                      | Description                                                                                                                                                               |
|--------------------|------------------------------------------------------------------------------------|---------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| promptPlaceholder  | LLL:EXT:imager/Resources/Private/Language/Backend/locallang.xlf:prompt.placeholder | LLL path to a label for placeholder for prompt field in backend                                                                                                           |
| promptValue        | LLL:EXT:imager/Resources/Private/Language/Backend/locallang.xlf:prompt.value       | LLL path for a default value for prompt field in backend                                                                                                                  |
| promptPrefix       | -                                                                                  | Prefix text that should be always added to the prompt at the beginning                                                                                                    |
| combinedIdentifier | 1:/_imager/                                                                        | Define where to store new ai generated images                                                                                                                             |
| aspectRatio        | 16:9                                                                               | Default ratio for new ai images. Must be one of this values: 1:1, 2:3, 3:2, 3:4, 4:3, 4:5, 5:4, 9:16, 16:9, 21:9                                                          |
| geminiModel        | -                                                                                  | Gemini model. If empty the default model `gemini-3-pro-image:generateContent` is used. Add a specific model or use the `GOOGLE_GEMINI_MODEL` environment variable instead |
| apiKey             | -                                                                                  | Google Gemini API key. You can let this value empty and simply use ENV_VAR "GOOGLE_API_KEY" instead if you want to use CI pipelines for this setting                      |

Note: It's recommended to use ENV vars for in2code/imager instead of saving the API-Key in Extension Manager configuration

```
GOOGLE_API_KEY=your_api_key_from_google
GOOGLE_GEMINI_MODEL=gemini-3.1-flash-image:generateContent
IMAGER_PROMPT_PREFIX="Use a neutral tone."
```

### Backend module "AI > Imager"

Settings can also be managed in the backend module **AI > Imager**, without access to the Extension Manager. The
module **AI** is shared by all in2code AI extensions (alternative, imager, sitescore, texter): each extension adds
its own submodule, so installing one or more of them results in one common "AI" module in the backend.

- TYPO3 13: main module **AI** in the module menu with one entry per installed extension
- TYPO3 14: module **Administration > AI** with a card based overview of all installed extensions

- Editable settings: `apiKey`, `geminiModel`, `promptPrefix`, `promptPlaceholder`, `promptValue`, `combinedIdentifier` and `aspectRatio`
- Values are stored in `sys_registry` (namespace `tx_imager`) and overrule the Extension Manager configuration. Empty
  fields fall back to the Extension Manager configuration or the default value.
- Environment variables (`GOOGLE_API_KEY`, `GOOGLE_GEMINI_MODEL`, `IMAGER_PROMPT_PREFIX`) always win - the related fields are
  shown as locked then. Invalid values in environment variables are ignored.
- Order of precedence: environment variable > backend module > Extension Manager configuration > default value
- `geminiModel` is chosen from a list of the image models available for the API key, grouped by Flash-Lite, Flash and Pro.
  The list is loaded from the Gemini API and cached for one day. Without API key or if the list cannot be loaded, the
  model identifier can be entered as text. With a custom provider, labels, environment variables and the model list come
  from the provider (see [Custom LLM Integration](#custom-llm-integration-like-dall-e-stable-diffusion-midjourney-etc)).
- Access is granted per backend user group: allow the module "AI" and the submodule of this extension. The API key and file/folder paths can only be seen
  and changed by administrators, the stored API key is never sent back to the browser.
  Settings that may cause costs (model and prompt prefix) can only be changed by administrators as well.
- Saving the settings requires the backend user to confirm the password (sudo mode, valid for all in2code AI
  extensions for 15 minutes). TYPO3 skips this confirmation in the Development context.
  Backend users without a local password (e.g. single sign-on) can only save the settings if the authentication
  extension handles the PSR-14 event `SudoModeVerifyEvent`.

## Extendability

There are some events in EXT:imager that can be used to

- Decide to hide the button in backend (\In2code\Imager\Events\ButtonAllowedEvent::class)
- Manipulate or overrule the template of the rendered button in backend (\In2code\Imager\Events\TemplateButtonEvent::class)
- Manipulte the URL and request values before sending to Gemini (\In2code\Imager\Events\BeforeRequestEvent::class)

## Custom LLM Integration (like DALL-E, Stable Diffusion, Midjourney, etc.)

Imager uses a factory pattern to allow custom LLM providers. By default, it uses Google Gemini,
but you can easily integrate other AI services (OpenAI DALL-E, Stable Diffusion, Midjourney, etc.).

### Implementing a Custom LLM Repository

1. Create a custom repository class implementing `RepositoryInterface` - see example for OpenAI DALL-E:

```php
<?php

declare(strict_types=1);

namespace Vendor\MyExtension\Domain\Repository\Llm;

use In2code\Imager\Domain\Repository\Llm\AbstractRepository;
use In2code\Imager\Domain\Repository\Llm\RepositoryInterface;
use In2code\Imager\Exception\ApiException;
use In2code\Imager\Exception\ConfigurationException;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Resource\StorageRepository;

class DallERepository extends AbstractRepository implements RepositoryInterface
{
    private string $apiKey = '';
    private string $apiUrl = 'https://api.openai.com/v1/images/generations';

    public function __construct(
        protected StorageRepository $storageRepository,
        protected ResourceFactory $resourceFactory,
        protected RequestFactory $requestFactory,
    ) {
        parent::__construct($storageRepository, $resourceFactory, $requestFactory);
        $this->apiKey = getenv('OPENAI_API_KEY') ?: '';
    }

    public function checkApiKey(): void
    {
        if ($this->apiKey === '') {
            throw new ConfigurationException('OpenAI API key not configured', 1735646100);
        }
    }

    public function getApiUrl(): string
    {
        return $this->apiUrl;
    }

    public function getImage(string $prompt): File
    {
        $this->checkApiKey();
        $imageData = $this->generateImageWithDallE($prompt);
        return $this->saveImageToStorage($imageData, $prompt);
    }

    protected function generateImageWithDallE(string $prompt): string
    {
        $payload = [
            'model' => 'dall-e-3',
            'prompt' => $prompt,
            'n' => 1,
            'size' => '1024x1024',
            'response_format' => 'b64_json',
        ];

        $options = [
            'headers' => [
                'Authorization' => 'Bearer ' . $this->apiKey,
                'Content-Type' => 'application/json',
            ],
            'body' => json_encode($payload),
        ];

        $response = $this->requestFactory->request($this->getApiUrl(), $this->requestMethod, $options);

        if ($response->getStatusCode() !== 200) {
            throw new ApiException(
                'Failed to generate image with DALL-E: ' . $response->getBody()->getContents(),
                1735646101
            );
        }

        $responseData = json_decode($response->getBody()->getContents(), true);

        if (isset($responseData['data'][0]['b64_json']) === false) {
            throw new ApiException('Invalid DALL-E API response structure', 1735646102);
        }

        $this->mimeType = 'image/png';
        return base64_decode($responseData['data'][0]['b64_json']);
    }
}
```

2. Register your custom repository in `ext_localconf.php`:

```php
<?php
defined('TYPO3') || die();

// Register custom LLM repository
$GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['imager']['llmRepositoryClass']
    = \Vendor\MyExtension\Domain\Repository\Llm\DallERepository::class;
```

3. Don't forget to:
   - Register your Repository in your `Services.yaml`
   - Set the required API key (e.g., `OPENAI_API_KEY` environment variable)
   - Flush TYPO3 caches after registration

**Hint**: The `AbstractRepository` base class provides methods for file storage, folder management,
and temporary file handling, so you only need to implement the image generation logic specific to your LLM provider.

### Use the settings module with your provider

The backend module works with every provider. Read the API key and the model in your repository with
`ConfigurationUtility::getApiKey()` and `ConfigurationUtility::getModel()` (instead of `getenv()` as in the example
above), then they can be maintained in the module. Implement the optional interfaces to describe your provider:

- `In2code\Imager\Domain\Repository\Llm\ProviderInterface` (static methods): the name shown in the labels (e.g. "OpenAI API key"),
  the environment variables for API key and model, the default model and the settings your provider ignores
  (they are disabled in the module)
- `In2code\Imager\Domain\Repository\Llm\ModelListProviderInterface`: return the available models for an API key, grouped
  (`['Group' => ['model-id' => 'Label']]`), to offer a select box instead of a text field. The list is requested on
  every call of the module, so cache it and use a short timeout

```php
class DallERepository extends AbstractRepository implements RepositoryInterface, ProviderInterface
{
    public static function getProviderName(): string
    {
        return 'OpenAI';
    }

    public static function getApiKeyEnvironmentVariable(): string
    {
        return 'OPENAI_API_KEY';
    }

    public static function getModelEnvironmentVariable(): string
    {
        return 'OPENAI_MODEL';
    }

    public static function getDefaultModel(): string
    {
        return 'dall-e-3';
    }

    public static function getUnsupportedSettings(string $model): array
    {
        return [];
    }

    // ...
}
```

Without these interfaces the module shows neutral labels ("API key", "Model") and a text field for the model.
API key and model are stored once per extension: after switching the provider, enter the key and the model of the new
provider.

## Changelog and breaking changes

| Version | Date       | State   | Description                                                         |
|---------|------------|---------|---------------------------------------------------------------------|
| 2.1.0   | 2026-07-05 | Feature | Make model overwritable via extension configuration or ENV variable |
| 2.0.1   | 2026-02-02 | Task    | Add funding section to composer.json file                           |
| 2.0.0   | 2026-01-01 | Feature | Support overruling of LlmRepository with a custom repository        |
| 1.4.0   | 2025-12-07 | Feature | Support TYPO3 14                                                    |
| 1.3.0   | 2025-12-04 | Feature | Add ddev as local environment                                       |
| 1.2.0   | 2025-11-29 | Feature | Add event to manipulate the rendered button in the backend          |
| 1.1.0   | 2025-11-27 | Task    | Add extension icon                                                  |
| 1.0.0   | 2025-11-27 | Task    | Initial release of in2code/imager                                   |



## Contribution with ddev

This repository provides a [DDEV](https://ddev.readthedocs.io)-backed development environment. If DDEV is installed, simply run the following
commands to quickly set up a local environment with example usages:

* `ddev start`
* `ddev initialize`

**Backend Login:**
```
Username: admin
Password: admin
```

**Installation hint:**

1. Install ddev before, see: https://ddev.readthedocs.io/en/stable/#installation
2. Install git-lfs before, see: https://git-lfs.github.com/
3. You can add the gemini API key in `.ddev/.env`:

```
GOOGLE_API_KEY=your_api_key_from_google
```