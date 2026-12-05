<?php

declare(strict_types=1);

namespace Cylancer\CyWatermark\Resource\Processing;

use Cylancer\CyWatermark\Domain\Model\SourceOption;
use Cylancer\CyWatermark\Service\Configuration;
use Cylancer\CyWatermark\Service\WatermarkService;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use TYPO3\CMS\Core\Resource\ProcessedFile;
use TYPO3\CMS\Core\Resource\Processing\ProcessorInterface;
use TYPO3\CMS\Core\Resource\Processing\TaskInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 *
 * This file is part of the "cy_watermark" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 *
 * (c) 2025-2026 C. Gogolin <service@cylancer.net>
 *
 * FAL image processor that stamps watermarks into processed images.
 * It is registered before the core LocalImageProcessor (see ext_localconf.php).
 */
class WatermarkProcessor implements ProcessorInterface, LoggerAwareInterface
{
    use LoggerAwareTrait;

    /**
     * Returns TRUE if this processor can process the given task.
     */
    public function canProcessTask(TaskInterface $task): bool
    {
        if (
            !GeneralUtility::makeInstance(LocalImageProcessor::class)->canProcessTask($task)
            || !$this->shouldProcess($task->getTargetFile())
        ) {
            return false;
        }

        $sourceFile = $task->getSourceFile();
        $watermarkService = GeneralUtility::makeInstance(WatermarkService::class);
        return match ($watermarkService->getSourceOption($sourceFile)) {
            SourceOption::CATEGORY => !empty($watermarkService->getCategoryWatermarkSettings($sourceFile)),
            SourceOption::IMAGE => $watermarkService->getFileWatermarkUid($sourceFile) !== null,
            default => false,
        };
    }

    /**
     * Processes the given task and stamps the watermark into the processed file.
     */
    public function processTask(TaskInterface $task): void
    {
        $targetFile = $task->getTargetFile();

        // A processed file that already exists in the processing folder carries the watermark
        // already. The core takes it over without processing; stamping it again would double it.
        $alreadyProcessed = $targetFile->getStorage()
            ->getProcessingFolder($task->getSourceFile())
            ->hasFile($task->getTargetFileName());

        /*
         * Special LocalImageProcessor: it always creates a copy of the image, so the watermark
         * never touches the original file. The core (FileProcessingService) persists the
         * processed file afterwards.
         */
        GeneralUtility::makeInstance(LocalImageProcessor::class)->processTask($task);

        if ($alreadyProcessed || !$task->isExecuted() || !$task->isSuccessful() || $targetFile->usesOriginalFile()) {
            return;
        }

        try {
            GeneralUtility::makeInstance(WatermarkService::class)->process($targetFile);
        } catch (\Throwable $e) {
            $this->logger?->error(
                \sprintf('Failed to add a watermark to image "%s".', $targetFile->getIdentifier()),
                ['exception' => $e]
            );
        }
    }

    private function shouldProcess(ProcessedFile $processedFile): bool
    {
        if ($processedFile->getTaskIdentifier() !== 'Image.CropScaleMask') {
            return false;
        }

        $minimumEdgeLength = self::getMinimumEdgeLength();
        if ($minimumEdgeLength !== null) {
            $processingConfiguration = $processedFile->getProcessingConfiguration();
            $isLargeEnough = false;
            foreach (['maxWidth', 'maxHeight', 'width', 'height'] as $key) {
                if (self::isLarger($processingConfiguration, $key, $minimumEdgeLength)) {
                    $isLargeEnough = true;
                    break;
                }
            }
            if (!$isLargeEnough) {
                return false;
            }
        }

        return WatermarkService::isSupportedMimeType($processedFile->getOriginalFile()->getMimeType())
            && $this->isStorageLocalAndWritable($processedFile);
    }

    private static function isLarger(array $configuration, string $key, int $minimum): bool
    {
        // Values like "600c" or "300m" are allowed in TypoScript; (int) uses the leading number.
        $value = (int)($configuration[$key] ?? 0);
        return $value > 0 && $value >= $minimum;
    }

    private function isStorageLocalAndWritable(ProcessedFile $file): bool
    {
        $storage = $file->getStorage();

        // Ignore files in fallback storage (e.g. files from extensions)
        if ($storage->getUid() === 0) {
            return false;
        }

        return $storage->getDriverType() === 'Local' && $storage->isWritable();
    }

    private static function getMinimumEdgeLength(): ?int
    {
        $minimumEdgeLength = Configuration::get('min_image_edge_length');
        return $minimumEdgeLength === null || $minimumEdgeLength === '' ? null : (int)$minimumEdgeLength;
    }
}
