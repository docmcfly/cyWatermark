<?php

defined('TYPO3') || die;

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

use Cylancer\CyWatermark\Domain\Model\Position;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

$translationKey = 'LLL:EXT:cy_watermark/Resources/Private/Language/locallang.xlf:';

$GLOBALS['TCA']['sys_category']['palettes']['tx_cywatermark_watermark_category_settings'] = [
    'label' => $translationKey . 'sys_file_metadata.tx_cywatermark_watermark_tab',
    'showitem' => 'tx_cywatermark_watermark_position, tx_cywatermark_watermark_relative_size, --linebreak--, tx_cywatermark_watermark_file',
];

ExtensionManagementUtility::addTCAcolumns('sys_category', [
    'tx_cywatermark_watermark_file' => [
        'exclude' => true,
        'label' => $translationKey . 'sys_category.tx_cywatermark_watermark_file',
        'config' => [
            'type' => 'file',
            'appearance' => [
                'createNewRelationLinkTitle' => $translationKey . 'add_category_watermark_file',
            ],
            'minitems' => 0,
            'maxitems' => 1,
            'allowed' => ['jpeg', 'png', 'jpg', 'bmp', 'gif', 'webp'],
        ],
    ],
    'tx_cywatermark_watermark_relative_size' => [
        'exclude' => true,
        'label' => $translationKey . 'sys_category.tx_cywatermark_watermark_relative_size',
        'description' => $translationKey . 'tx_cywatermark_watermark_relative_size.description',
        'config' => [
            'type' => 'number',
            'nullable' => true,
            'default' => 25,
            'range' => [
                'lower' => 1,
                'upper' => 100,
            ],
            'mode' => 'useOrOverridePlaceholder',
            'placeholder' => $translationKey . 'tx_cywatermark_watermark_relative_size.placeholder',
        ],
    ],
    'tx_cywatermark_watermark_position' => [
        'exclude' => true,
        'label' => $translationKey . 'sys_file_metadata.tx_cywatermark_watermark_position',
        'config' => [
            'type' => 'select',
            'renderType' => 'selectSingle',
            'items' => [
                ['label' => $translationKey . 'tx_cywatermark_watermark_position.top_left', 'value' => Position::TOP_LEFT->value],
                ['label' => $translationKey . 'tx_cywatermark_watermark_position.top_right', 'value' => Position::TOP_RIGHT->value],
                ['label' => $translationKey . 'tx_cywatermark_watermark_position.bottom_left', 'value' => Position::BOTTOM_LEFT->value],
                ['label' => $translationKey . 'tx_cywatermark_watermark_position.bottom_right', 'value' => Position::BOTTOM_RIGHT->value],
                ['label' => $translationKey . 'tx_cywatermark_watermark_position.center', 'value' => Position::CENTER->value],
                ['label' => $translationKey . 'tx_cywatermark_watermark_position.diagonal_slash', 'value' => Position::DIAGONAL_SLASH->value],
                ['label' => $translationKey . 'tx_cywatermark_watermark_position.diagonal_backslash', 'value' => Position::DIAGONAL_BACKSLASH->value],
            ],
            'default' => Position::BOTTOM_RIGHT->value,
        ],
    ],
]);

ExtensionManagementUtility::addToAllTCAtypes(
    'sys_category',
    '--div--;' . $translationKey . 'sys_file_metadata.tx_cywatermark_watermark_tab, --palette--;;tx_cywatermark_watermark_category_settings'
);
