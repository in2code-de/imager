<?php

declare(strict_types=1);

namespace In2code\Imager\Domain\Repository\Llm;

use In2code\Imager\Domain\Service\GeminiModelListService;
use In2code\Imager\Events\BeforeRequestEvent;
use In2code\Imager\Exception\ApiException;
use In2code\Imager\Exception\ConfigurationException;
use In2code\Imager\Utility\ConfigurationUtility;
use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Resource\StorageRepository;

class GeminiRepository extends AbstractRepository implements
    RepositoryInterface,
    ProviderInterface,
    ModelListProviderInterface
{
    private const PROVIDER_NAME = 'Gemini';
    private const ENVIRONMENT_API_KEY = 'GOOGLE_API_KEY';
    private const ENVIRONMENT_MODEL = 'GOOGLE_GEMINI_MODEL';
    private const DEFAULT_MODEL = 'gemini-3-pro-image:generateContent';

    private string $apiKey;
    private string $apiUrl = 'https://generativelanguage.googleapis.com/v1beta/models/';
    private string $model;
    private ?GeminiModelListService $modelListService = null;

    public function __construct(
        protected StorageRepository $storageRepository,
        protected ResourceFactory $resourceFactory,
        protected RequestFactory $requestFactory,
        private readonly EventDispatcherInterface $eventDispatcher,
    ) {
        parent::__construct($storageRepository, $resourceFactory, $requestFactory);
        $this->apiKey = ConfigurationUtility::getApiKey();
        $this->model = ConfigurationUtility::getModel();
    }

    // Method injection keeps the constructor compatible for classes extending this repository
    public function injectModelListService(GeminiModelListService $modelListService): void
    {
        $this->modelListService = $modelListService;
    }

    public static function getProviderName(): string
    {
        return self::PROVIDER_NAME;
    }

    public static function getApiKeyEnvironmentVariable(): string
    {
        return self::ENVIRONMENT_API_KEY;
    }

    public static function getModelEnvironmentVariable(): string
    {
        return self::ENVIRONMENT_MODEL;
    }

    public static function getDefaultModel(): string
    {
        return self::DEFAULT_MODEL;
    }

    public static function getUnsupportedSettings(string $model): array
    {
        return [];
    }

    public function getAvailableModels(string $apiKey): array
    {
        return $this->modelListService?->getGroupedModels($apiKey) ?? [];
    }

    public function checkApiKey(): void
    {
        if ($this->apiKey === '') {
            throw new ConfigurationException('Google API key not configured', 1764254036);
        }
    }

    public function getApiUrl(): string
    {
        return $this->apiUrl . $this->model;
    }

    public function getImage(string $prompt): File
    {
        $this->checkApiKey();
        $imageData = $this->generateImageContentWithGemini($prompt);
        return $this->saveImageToStorage($imageData, $prompt);
    }

    /**
     * Generate image content using Google Gemini API
     *
     * @param string $prompt
     * @return string Binary image data
     * @throws ApiException
     */
    protected function generateImageContentWithGemini(string $prompt): string
    {
        $payload = [
            'contents' => [
                [
                    'parts' => [
                        [
                            'text' => ConfigurationUtility::getConfigurationByKey('promptPrefix') . PHP_EOL . $prompt,
                        ],
                    ],
                ],
            ],
            'generationConfig' => [
                'responseModalities' => ['image'],
                'imageConfig' => [
                    'aspectRatio' => ConfigurationUtility::getConfigurationByKey('aspectRatio'),
                ],
            ],
        ];
        $additionalOptions = [
            // Guzzle exceptions on 4xx/5xx truncate the response body that contains the actual API error
            'http_errors' => false,
            'headers' => [
                'x-goog-api-key' => $this->apiKey,
                'Content-Type' => 'application/json',
            ],
            'body' => json_encode($payload),
        ];
        $event = $this->eventDispatcher->dispatch(
            new BeforeRequestEvent($this->getApiUrl(), $additionalOptions)
        );
        $response = $this->requestFactory->request($event->getApiUrl(), $this->requestMethod, $event->getAdditionalOptions());
        if ($response->getStatusCode() !== 200) {
            throw new ApiException('Failed to generate image (HTTP ' . $response->getStatusCode() . '): '
                . $this->getErrorMessage($response->getBody()->getContents()), 1764248401);
        }
        $responseData = json_decode($response->getBody()->getContents(), true);
        if (isset($responseData['candidates'][0]['content']['parts']) === false) {
            throw new ApiException('Invalid response from Gemini API: ' . json_encode($responseData), 1764248402);
        }
        foreach ($responseData['candidates'][0]['content']['parts'] as $part) {
            if (isset($part['inlineData']['data'])) {
                $this->mimeType = $part['inlineData']['mimeType'] ?? 'image/png';
                return base64_decode($part['inlineData']['data']);
            }
        }
        throw new ApiException('No image data found in response', 1764248403);
    }
}
