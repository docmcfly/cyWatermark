<?php

declare(strict_types=1);

namespace Cylancer\CyWatermark\Service;

use Cylancer\CyWatermark\Domain\Model\Position;
use Cylancer\CyWatermark\Domain\Model\SourceOption;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileInterface;
use TYPO3\CMS\Core\Resource\FileRepository;
use TYPO3\CMS\Core\Resource\ProcessedFile;
use TYPO3\CMS\Core\Resource\ProcessedFileRepository;
use TYPO3\CMS\Core\SingletonInterface;

/**
 *
 * This file is part of the "cy_watermark" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 *
 * (c) 2025-2026 C. Gogolin <service@cylancer.net>
 *
 */
final class WatermarkService implements SingletonInterface, LoggerAwareInterface
{
    use LoggerAwareTrait;

    private const PADDING = 10;

    /**
     * PNG filter names allowed in the extension setting "image_save_options" (key "filter").
     */
    private const PNG_FILTERS = [
        'NO_FILTER' => PNG_NO_FILTER,
        'FILTER_NONE' => PNG_FILTER_NONE,
        'FILTER_SUB' => PNG_FILTER_SUB,
        'FILTER_UP' => PNG_FILTER_UP,
        'FILTER_AVG' => PNG_FILTER_AVG,
        'FILTER_PAETH' => PNG_FILTER_PAETH,
        'ALL_FILTERS' => PNG_ALL_FILTERS,
    ];

    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly FileRepository $fileRepository,
        private readonly ProcessedFileRepository $processedFileRepository,
        private readonly CacheManager $cacheManager,
    ) {}

    public function getSourceOption(File $file): ?SourceOption
    {
        $source = $file->getMetaData()->get()['tx_cywatermark_watermark_source'] ?? null;
        return $source === null || $source === '' ? null : SourceOption::tryFrom((int)$source);
    }

    public function process(ProcessedFile $processedFile): void
    {
        $originalFile = $processedFile->getOriginalFile();
        switch ($this->getSourceOption($originalFile)) {
            case SourceOption::CATEGORY:
                foreach ($this->getCategoryWatermarkSettings($originalFile) as $setting) {
                    $this->addWatermark(
                        $processedFile,
                        (int)$setting['tx_cywatermark_watermark_file'],
                        $setting['tx_cywatermark_watermark_position'],
                        $setting['tx_cywatermark_watermark_relative_size']
                    );
                }
                return;
            case SourceOption::IMAGE:
                $watermarkUid = $this->getFileWatermarkUid($originalFile);
                if ($watermarkUid !== null) {
                    $metaData = $originalFile->getMetaData()->get();
                    $this->addWatermark(
                        $processedFile,
                        $watermarkUid,
                        $metaData['tx_cywatermark_watermark_position'] ?? null,
                        $metaData['tx_cywatermark_watermark_relative_size'] ?? null
                    );
                }
                return;
            default:
                // SourceOption::NONE or no/unknown value: no watermark
                return;
        }
    }

    public static function isSupportedMimeType(string $mimeType): bool
    {
        $supportedMimeTypes = (string)Configuration::get('mime_types');
        if ($supportedMimeTypes === '') {
            return false;
        }
        $supportedMimeTypes = array_map('trim', explode(',', strtolower($supportedMimeTypes)));
        return in_array(strtolower($mimeType), $supportedMimeTypes, true);
    }

    /**
     * @return list<array{uid: int, tx_cywatermark_watermark_file: int, tx_cywatermark_watermark_relative_size: ?int, tx_cywatermark_watermark_position: int}>
     */
    public function getCategoryWatermarkSettings(File $file): array
    {
        $metaDataUid = (int)($file->getMetaData()->get()['uid'] ?? 0);
        if ($metaDataUid === 0) {
            return [];
        }

        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_category_record_mm');
        $categoryUids = $queryBuilder
            ->select('uid_local')
            ->from('sys_category_record_mm')
            ->where(
                $queryBuilder->expr()->eq('tablenames', $queryBuilder->createNamedParameter('sys_file_metadata')),
                $queryBuilder->expr()->eq('fieldname', $queryBuilder->createNamedParameter('categories')),
                $queryBuilder->expr()->eq('uid_foreign', $queryBuilder->createNamedParameter($metaDataUid, Connection::PARAM_INT))
            )
            ->executeQuery()
            ->fetchFirstColumn();
        if ($categoryUids === []) {
            return [];
        }

        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_category');
        return $queryBuilder
            ->select(
                'sc.uid AS uid',
                'sfr.uid_local AS tx_cywatermark_watermark_file',
                'sc.tx_cywatermark_watermark_relative_size AS tx_cywatermark_watermark_relative_size',
                'sc.tx_cywatermark_watermark_position AS tx_cywatermark_watermark_position'
            )
            ->from('sys_category', 'sc')
            ->join(
                'sc',
                'sys_file_reference',
                'sfr',
                (string)$queryBuilder->expr()->and(
                    $queryBuilder->expr()->eq('sfr.uid_foreign', $queryBuilder->quoteIdentifier('sc.uid')),
                    $queryBuilder->expr()->eq('sfr.tablenames', $queryBuilder->createNamedParameter('sys_category')),
                    $queryBuilder->expr()->eq('sfr.fieldname', $queryBuilder->createNamedParameter('tx_cywatermark_watermark_file'))
                )
            )
            ->where(
                $queryBuilder->expr()->in('sc.uid', $queryBuilder->createNamedParameter(array_map('intval', $categoryUids), Connection::PARAM_INT_ARRAY))
            )
            ->executeQuery()
            ->fetchAllAssociative();
    }

    public function getFileWatermarkUid(File $file): ?int
    {
        $metaDataUid = (int)($file->getMetaData()->get()['uid'] ?? 0);
        if ($metaDataUid === 0) {
            return null;
        }

        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_file_reference');
        $uid = $queryBuilder
            ->select('uid_local')
            ->from('sys_file_reference')
            ->where(
                $queryBuilder->expr()->eq('uid_foreign', $queryBuilder->createNamedParameter($metaDataUid, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('tablenames', $queryBuilder->createNamedParameter('sys_file_metadata')),
                $queryBuilder->expr()->eq('fieldname', $queryBuilder->createNamedParameter('tx_cywatermark_watermark_file'))
            )
            ->executeQuery()
            ->fetchOne();
        return $uid === false ? null : (int)$uid;
    }

    public function clearProcessedFileCacheFromCategory(int $categoryUid): void
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_category_record_mm');
        $fileUids = $queryBuilder
            ->select('sfm.file')
            ->from('sys_category_record_mm', 'crm')
            ->join('crm', 'sys_file_metadata', 'sfm', $queryBuilder->expr()->eq('crm.uid_foreign', $queryBuilder->quoteIdentifier('sfm.uid')))
            ->where(
                $queryBuilder->expr()->eq('crm.tablenames', $queryBuilder->createNamedParameter('sys_file_metadata')),
                $queryBuilder->expr()->eq('crm.uid_local', $queryBuilder->createNamedParameter($categoryUid, Connection::PARAM_INT))
            )
            ->executeQuery()
            ->fetchFirstColumn();
        $this->clearProcessedFileCacheOfFiles($fileUids);
    }

    public function clearProcessedFileCacheFromFileMetaData(int $metaDataUid): void
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_file_metadata');
        $fileUids = $queryBuilder
            ->select('file')
            ->from('sys_file_metadata')
            ->where(
                $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($metaDataUid, Connection::PARAM_INT))
            )
            ->executeQuery()
            ->fetchFirstColumn();
        $this->clearProcessedFileCacheOfFiles($fileUids);
    }

    /**
     * Removes the processed files of the given files and flushes the pages which show them.
     */
    private function clearProcessedFileCacheOfFiles(array $fileUids): void
    {
        $fileUids = array_values(array_unique(array_map('intval', $fileUids)));
        if ($fileUids === []) {
            return;
        }

        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_file_processedfile');
        $processedFileUids = $queryBuilder
            ->select('uid')
            ->from('sys_file_processedfile')
            ->where(
                $queryBuilder->expr()->in('original', $queryBuilder->createNamedParameter($fileUids, Connection::PARAM_INT_ARRAY))
            )
            ->executeQuery()
            ->fetchFirstColumn();
        $this->deleteProcessedFiles($processedFileUids);

        // Pages are only tagged with these tags if the feature "frontend.cache.autoTagging" is enabled.
        $this->cacheManager->flushCachesInGroupByTags(
            'pages',
            array_map(static fn(int $fileUid): string => 'sys_file_' . $fileUid, $fileUids)
        );
    }

    private function deleteProcessedFiles(array $processedFileUids): void
    {
        foreach ($processedFileUids as $uid) {
            try {
                $processedFile = $this->processedFileRepository->findByUid((int)$uid);
                if ($processedFile->usesOriginalFile()) {
                    // There is no file to delete, but the record would keep delivering the original.
                    $this->processedFileRepository->remove($processedFile);
                } else {
                    $processedFile->delete(true);
                }
            } catch (\Throwable $e) {
                $this->logger?->warning(
                    \sprintf('Failed to remove processed file with uid %d.', (int)$uid),
                    ['exception' => $e]
                );
            }
        }
    }

    private function addWatermark(ProcessedFile $processedFile, int $watermarkFileUid, mixed $position, mixed $relativeSize): void
    {
        try {
            $watermarkFile = $this->fileRepository->findByUid($watermarkFileUid);
        } catch (\Throwable $e) {
            $this->logger?->warning(
                \sprintf('Watermark file with uid %d not found, image "%s" stays without watermark.', $watermarkFileUid, $processedFile->getIdentifier()),
                ['exception' => $e]
            );
            return;
        }
        $position = Position::tryFrom((int)$position) ?? Position::BOTTOM_RIGHT;
        $relativeSize = $relativeSize === null || $relativeSize === '' ? null : (int)$relativeSize;

        $background = self::createImage($processedFile);
        $watermark = self::createImage($watermarkFile);
        if ($background === null || $watermark === null) {
            $this->logger?->warning(\sprintf(
                'Could not read image "%s" or watermark "%s", no watermark added.',
                $processedFile->getIdentifier(),
                $watermarkFile->getIdentifier()
            ));
            return;
        }
        imagealphablending($watermark, true);

        $bgWidth = imagesx($background);
        $bgHeight = imagesy($background);
        $target = imagecreatetruecolor($bgWidth, $bgHeight);
        imagealphablending($target, true);

        if ($position === Position::DIAGONAL_SLASH || $position === Position::DIAGONAL_BACKSLASH) {
            $angle = rad2deg(atan($bgHeight / $bgWidth));
            $watermark = imagerotate(
                $watermark,
                $position === Position::DIAGONAL_SLASH ? $angle : -$angle,
                imagecolorallocatealpha($watermark, 0, 0, 0, 127)
            );
        }
        $wmWidth = imagesx($watermark);
        $wmHeight = imagesy($watermark);
        if ($relativeSize !== null && $relativeSize > 0) {
            $scale = min(
                ($bgWidth - 2 * self::PADDING) * $relativeSize / 100 / $wmWidth,
                ($bgHeight - 2 * self::PADDING) * $relativeSize / 100 / $wmHeight
            );
            $wmWidth = max(1, (int)round($wmWidth * $scale));
            $wmHeight = max(1, (int)round($wmHeight * $scale));
            $watermark = imagescale($watermark, $wmWidth, $wmHeight);
        }

        [$posX, $posY] = match ($position) {
            Position::TOP_LEFT => [self::PADDING, self::PADDING],
            Position::TOP_RIGHT => [$bgWidth - $wmWidth - self::PADDING, self::PADDING],
            Position::BOTTOM_LEFT => [self::PADDING, $bgHeight - $wmHeight - self::PADDING],
            Position::BOTTOM_RIGHT => [$bgWidth - $wmWidth - self::PADDING, $bgHeight - $wmHeight - self::PADDING],
            // Center, diagonal slash and diagonal backslash: exactly in the middle
            default => [($bgWidth - $wmWidth) / 2, ($bgHeight - $wmHeight) / 2],
        };

        imagecopy($target, $background, 0, 0, 0, 0, $bgWidth, $bgHeight);
        imagecopy($target, $watermark, (int)round($posX), (int)round($posY), 0, 0, $wmWidth, $wmHeight);

        $localFile = $this->saveImage($target, $processedFile);
        if ($localFile !== null) {
            $processedFile->updateWithLocalFile($localFile);
        }

        imagedestroy($target);
        imagedestroy($background);
        imagedestroy($watermark);
    }

    private static function createImage(FileInterface $file): ?\GdImage
    {
        $filePath = $file->getForLocalProcessing(false);
        $image = match (strtolower($file->getExtension())) {
            'jpg', 'jpeg' => imagecreatefromjpeg($filePath),
            'png' => imagecreatefrompng($filePath),
            'bmp' => imagecreatefrombmp($filePath),
            'gif' => imagecreatefromgif($filePath),
            'webp' => imagecreatefromwebp($filePath),
            default => false,
        };
        return $image === false ? null : $image;
    }

    private function saveImage(\GdImage $image, ProcessedFile $processedFile): ?string
    {
        $localFile = $processedFile->getForLocalProcessing(true);
        $type = strtolower($processedFile->getExtension());
        $options = $this->getImageSaveOptions($type === 'jpg' ? 'jpeg' : $type);
        $quality = (int)($options['quality'] ?? -1);
        $success = match ($type) {
            'jpg', 'jpeg' => imagejpeg($image, $localFile, $quality),
            'png' => imagepng($image, $localFile, $quality, $this->getPngFilter($options)),
            'bmp' => imagebmp($image, $localFile, (bool)($options['compressed'] ?? true)),
            'gif' => imagegif($image, $localFile),
            'webp' => imagewebp($image, $localFile, $quality),
            default => false,
        };
        if (!$success) {
            $this->logger?->warning(\sprintf('Could not save image "%s" (type "%s").', $processedFile->getIdentifier(), $type));
            return null;
        }
        return $localFile;
    }

    /**
     * Options of one image type from the extension setting "image_save_options" (JSON).
     */
    private function getImageSaveOptions(string $type): array
    {
        $imageSaveOptions = (string)Configuration::get('image_save_options');
        if ($imageSaveOptions === '') {
            return [];
        }
        $options = json_decode($imageSaveOptions, true);
        if (!is_array($options)) {
            $this->logger?->warning('The extension setting "image_save_options" is not valid JSON, default values are used.');
            return [];
        }
        return is_array($options[$type] ?? null) ? $options[$type] : [];
    }

    private function getPngFilter(array $options): int
    {
        $filter = strtoupper((string)($options['filter'] ?? ''));
        if ($filter === '') {
            return -1;
        }
        if (!isset(self::PNG_FILTERS[$filter])) {
            $this->logger?->warning(\sprintf(
                'Unknown PNG filter "%s" in extension setting "image_save_options", allowed: %s.',
                $filter,
                implode(', ', array_keys(self::PNG_FILTERS))
            ));
            return -1;
        }
        return self::PNG_FILTERS[$filter];
    }
}
