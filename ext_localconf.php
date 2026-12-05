<?php

defined('TYPO3') || die();

use Cylancer\CyWatermark\Resource\Processing\WatermarkProcessor;
use Cylancer\CyWatermark\Hook\DataHandlerHook;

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


$GLOBALS['TYPO3_CONF_VARS']['SYS']['fal']['processors']['CyWatermarkProcessor'] = [
    'className' => WatermarkProcessor::class,
    'before' => ['LocalImageProcessor'],
];

$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass']['cy_watermark'] = DataHandlerHook::class;
