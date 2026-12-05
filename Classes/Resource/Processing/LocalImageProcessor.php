<?php

declare(strict_types=1);

namespace Cylancer\CyWatermark\Resource\Processing;

use TYPO3\CMS\Core\Imaging\GraphicalFunctions;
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
 * Local image processor that always creates a copy of the image.
 *
 * The core processor uses the original file if no scaling is necessary. The watermark
 * must never be stamped into the original file, so this processor forces a copy in that
 * case (see https://forge.typo3.org/issues/107290). Everything else is done by the core.
 */
class LocalImageProcessor extends \TYPO3\CMS\Core\Resource\Processing\LocalImageProcessor
{
    protected function processCropScaleMaskWithLocalFile(TaskInterface $task, string $originalFileName): ?array
    {
        $result = parent::processCropScaleMaskWithLocalFile($task, $originalFileName);

        $configuration = $task->getTargetFile()->getProcessingConfiguration();
        if ($result !== null || is_array($configuration['maskImages'] ?? null)) {
            return $result;
        }

        // The core would use the original file: force a copy.
        $targetFileExtension = $task->getTargetFileExtension();
        $image = GeneralUtility::makeInstance(GraphicalFunctions::class)->resize(
            $originalFileName,
            $targetFileExtension,
            $configuration['width'] ?? '',
            $configuration['height'] ?? '',
            $configuration['additionalParameters'] ?? '',
            $configuration,
            true
        );
        if ($image === null || $image->getRealPath() === realpath($originalFileName)) {
            return null;
        }

        return [
            'width' => $image->getWidth(),
            'height' => $image->getHeight(),
            'filePath' => $image->getRealPath(),
            'remapProcessedTargetFileExtension' => $targetFileExtension !== $image->getExtension()
                ? $image->getExtension()
                : null,
        ];
    }
}
