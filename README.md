# TYPO3 Extension :: cy_watermark

Watermarks for frontend images: the extension stamps a watermark (for example your logo or a copyright notice) into the images that TYPO3 renders for the website. The watermark is defined per image or per category. The original files in the file list stay unchanged.

## Change log

* 1.1.4 :: FIX: After changing watermark settings or categories, images which were delivered as the original file now get the watermark too; the cache of the pages showing the changed images is flushed (needs the feature `frontend.cache.autoTagging`).
* 1.1.3 :: DOC: README restructured (requirements, limitations, installation, configuration, using, known issues) and checked against the current forms; unified license headers in all PHP files.
* 1.1.2 :: MTN: Translation files cleaned up (XLIFF 1.2, duplicate and empty entries removed, typos fixed, clearer labels such as “Relative size (percent)” and “Watermark file”); new help text below the field “Relative size”.
* 1.1.1 :: MTN: Removed `ext_emconf.php`; all metadata (title, description, version, dependencies) is now only in `composer.json` (supported since TYPO3 14.2 also in classic mode).
* 1.1.0 :: UPD: Backend forms: the tab “Watermark settings” is only shown for image files; position, relative size and watermark file of an image are only shown if the source is “From specified file” (the form reloads when the source changes); the relative size is a number field between 1 and 100 in categories and images, an empty value (checkbox not set) means the original size of the watermark file. Select items use the TCA format of TYPO3 12+.
* 1.0.4 :: MTN: Renamed the image processor class `Hook\WatermarkHookImpl` to `Resource\Processing\WatermarkProcessor` (it is a FAL processor, not a hook) and removed five unused methods.
* 1.0.3 :: FIX: More robust watermark processing: a missing watermark file, an unknown position or an unreadable image are logged and skipped instead of breaking the image rendering; images are read via the FAL API instead of building the path by hand; an image that already exists in the processing folder is no longer stamped a second time; the minimum edge length now also works with values like `600c` or `1200m`; database parameters use the TYPO3 14 parameter types.
* 1.0.2 :: FIX: The positions "Center" and "Diagonal" place the watermark exactly in the middle (it was shifted 10 px to the top left).
* 1.0.1 :: FIX: The extension setting "image_save_options" had no effect (a typo always returned empty options). WebP now uses its own quality instead of the PNG quality, BMP reads the key `compressed`, and the PNG filter accepts the names from the default value (`NO_FILTER`, `FILTER_NONE`, `FILTER_SUB`, `FILTER_UP`, `FILTER_AVG`, `FILTER_PAETH`, `ALL_FILTERS`). Unknown values are logged and the PHP default is used.
* 1.0.0 :: UPD: **Breaking change:** Requires TYPO3 14.3 and PHP 8.2 (TYPO3 13.4 is no longer supported). Fixed the extension key in `composer.json` (`cywatermark` → `cy_watermark`); with the wrong key TYPO3 could register the extension under the wrong name. Removed the empty `ext_tables.php` and the import of an empty TypoScript file. Adapted the image processing to TYPO3 14 (the core helper `LocalCropScaleMaskHelper` no longer exists): the extension's own image processor now only extends the core `LocalImageProcessor` and forces a copy of the image when the core would use the original file, without copying any core code. The watermark is only stamped if such a copy was created, so the original file is never changed.

<details>
<summary>Older versions (before 1.0.0)</summary>

* 0.9.2 FIX Cached images with watermark cleaned if the categories changed form the file meta data.
* 0.9.1 FIX The minimum image edge filter ignors values with zero and with null.
* 0.9.0 UPD Add a clean mechanismus. Cached images with watermark is deleted if the a category or files meta data is changed.
* 0.8.0 UPD Add a minimum edge length configuration.
* 0.7.0 FIX Fix the database defaults *thanks to Garvin Hicking*
* 0.6.0 FIX Fix the composer file.
* 0.5.0 RMV Remove XClass api call.
* 0.4.1 FIX Fix an option text.
* 0.4.0 UPD Connect the extension settings to the watermark service.
* 0.3.0 DOC Add a readme documentation.
* 0.2.0 INI beta version
* 0.1.0 INI version
* 0.0.1 INI initial

</details>

## Requirements

* TYPO3 14.3
* PHP 8.2 or newer with the GD extension (`ext-gd`)
* A local, writable file storage (for example `fileadmin/`)

## Limitations

* Only the images that TYPO3 **processes** for the website get a watermark (scaled or cropped images, for example in the content element “Text & Media”). The **original file** stays unchanged and is still reachable by its direct URL (for example `fileadmin/…`). If the original must not be public, protect the folder separately.
* Only image files on local, writable storages are processed. Files of extensions (fallback storage) are skipped.
* Only images whose requested width or height reaches the minimum edge length are processed (see “Configuration”). Small thumbnails in the backend therefore stay without a watermark.
* The watermark is stamped once when TYPO3 creates the processed image. See “Known issues” if you change settings later.

## Installation

1. Install the extension:
   * Composer mode: add the repository (<https://github.com/docmcfly/cyWatermark>) as a VCS repository to your `composer.json` and run `composer require cylancer/cy_watermark`.
   * Classic mode: copy the extension into `typo3conf/ext/cy_watermark/` and activate it under *System > Extensions*.
2. Update the database structure: *Admin Tools > Maintenance > Analyze Database Structure*. The extension adds fields to `sys_file_metadata` and `sys_category`.
3. Flush all caches: *Admin Tools > Maintenance > Flush TYPO3 and PHP Cache*.

There is no site set or TypoScript to include; the extension works as soon as it is active.

**Recommended:** Enable the feature `frontend.cache.autoTagging` (*Admin Tools > Settings > Feature Toggles*) and flush all caches once. Then changes of watermarks and categories are visible on the website immediately. The feature affects the whole TYPO3 instance, and TYPO3 declares its file handling as experimental.

## Configuration

*Admin Tools > Settings > Extension Configuration > cy_watermark*

![Extension settings](Documentation/Images/configuration-extension.png)

* **In JSON format, you can specify the PHP-supported memory options for each image format here** (`image_save_options`)
  \
  Here are the default values in a pretty format:

  ```JSON
  {
    "jpeg": { "quality": 75 },
    "webp": { "quality": 80 },
    "bmp":  { "compressed": true },
    "png":  { "quality": -1, "filter": "NO_FILTER" }
  }
  ```

  Allowed keys per image format:

  | Format | Key | Values |
  | --- | --- | --- |
  | `jpeg` | `quality` | 0 (small file) to 100 (best quality), -1 = PHP default (about 75) |
  | `webp` | `quality` | 0 to 100, -1 = PHP default (about 80) |
  | `png` | `quality` | compression level 0 (none) to 9 (strongest), -1 = PHP default |
  | `png` | `filter` | `NO_FILTER`, `FILTER_NONE`, `FILTER_SUB`, `FILTER_UP`, `FILTER_AVG`, `FILTER_PAETH`, `ALL_FILTERS` |
  | `bmp` | `compressed` | `true` or `false` |

  *Hint:* The GIF format has no save options (see [PHP: imagegif - Manual](https://www.php.net/manual/en/function.imagegif.php)). Invalid JSON or unknown values are written to the TYPO3 log and the PHP defaults are used.

* **Supported mime types (comma separated)** (`mime_types`)
  \
  Only images of these types get a watermark. Default:

  ```Code
  image/jpeg,image/png,image/gif,image/webp,image/bmp
  ```

* **Minimum image edge length (positive Integer)** (`min_image_edge_length`)
  \
  Only images whose requested width, height, maximum width or maximum height is at least this value (in pixels) get a watermark. Leave it empty to process all sizes. Default:

  ```Code
  150
  ```

After changing these settings, remove the processed images (see “Known issues”), otherwise the existing images keep their old watermark.

### Logging

Problems (missing watermark file, unreadable image, invalid settings) are written to the TYPO3 log (`var/log/typo3_*.log`) and the image is shown without a watermark.

## Using

### 1. Prepare a watermark

Create a watermark image, for example a PNG with a transparent background and semi-transparent text, and upload it in the file list. Allowed formats: JPG, PNG, GIF, WebP and BMP.

![Creating a watermark](Documentation/Images/creating-watermark.png)

![Uploaded watermark](Documentation/Images/uploaded-watermark.png)

### 2. Watermark via category (default)

1. Create a category (for example in a system folder) and open the tab **Watermark settings**:

   ![Creating a watermark category](Documentation/Images/creating-category.png)

   | Field | Meaning |
   | --- | --- |
   | Watermark position | Top left, Top right, Bottom left, Bottom right (each with a 10 px margin), Center, Diagonal ( / ), Diagonal ( \ ). The diagonal positions rotate the watermark along the image diagonal. Default: Bottom right. |
   | Relative size (percent) | 1 to 100: the share of the image (minus the margin) the watermark fills at most; its aspect ratio is kept. Without the checkbox the field is empty and the watermark keeps its original size. Default: 25. |
   | Watermark file | The watermark image from step 1. |

   ![Select watermark file, position, and size](Documentation/Images/set-category-watermark.png)

2. Edit the metadata of an image (file list > image > *Edit metadata*). In the tab **Watermark settings** the source **From category (default)** is preselected:

   ![Watermark via category source](Documentation/Images/set-category-watermarksource.png)

3. Assign the category to the image in the tab **Categories**:

   ![Choose watermark category](Documentation/Images/set-category.png)

All categories of the image that have a watermark file are applied. Categories without a watermark file are ignored.

### 3. Watermark per image

Edit the metadata of the image and choose the source **From specified file**. Then the fields *Watermark position*, *Relative size (percent)* and *Watermark file* appear (the form reloads) and are used instead of the categories:

![Set individual watermark on the image](Documentation/Images/set-individual-watermark.png)

### 4. No watermark

Choose the source **No watermark** to show an image without a watermark, even if it has a category with a watermark.

The tab **Watermark settings** is only shown for image files.

### Result

![Result](Documentation/Images/result.png)

## Known issues

* **Changes and already processed images:** If you change the watermark settings of an image or a category, or the categories of an image, the extension removes the processed images of the affected files automatically; they get the new watermark when the page is rendered the next time. With the feature `frontend.cache.autoTagging` (see “Installation”) the cache of the pages showing these images is flushed automatically. Without it, flush the frontend caches by hand, otherwise images may be missing or stay without the new watermark.
* **Browser cache:** A newly stamped image can keep its URL, so visitors may see the old version until their browser reloads it.
* **Assigning files in the category record** (field *Items*) does not remove processed images. Assign the category in the metadata of the image.
* **Changes of the extension settings** (save options, mime types, minimum edge length) are not applied to images that were already processed. Remove the processed files: *Admin Tools > Maintenance > Remove Temporary Assets*, entry `_processed_` (last entry in the list):

  ![Deleting the _processed_ files (last entry in the list)](Documentation/Images/workaround-remove-processed-files.png)
