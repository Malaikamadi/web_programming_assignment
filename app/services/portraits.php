<?php
/**
 * Homepage portrait panorama ("The Future of Tech Includes Her").
 *
 * Each entry describes one portrait card. Image files live in assets/images/portraits/
 * and follow the naming pattern {file}-360.{webp|avif} and {file}-640.{webp|avif}
 * (4:5 crops at 360x450 and 640x800). The WebP pair is required; AVIF is optional.
 *
 * To feature real Django Girls Sierra Leone members, export their approved photos with
 * the same naming pattern, update 'file', 'alt', 'tone' and 'credit', and set
 * 'placeholder' => false. See assets/images/portraits/README.md for the full steps.
 */

require_once __DIR__ . '/../bootstrap.php';

const PORTRAIT_ASSET_DIR = 'assets/images/portraits';
const PORTRAIT_MIN_CARDS = 10; // keeps the ring seamless; shorter lists are repeated decoratively

/**
 * Portrait records in display order.
 *   file        base filename without the size suffix or extension
 *   alt         visible-content description for screen readers (never invent a name or job)
 *   tone        background colour shown while the photo loads (prevents empty flashes)
 *   focus       CSS object-position, used if a replacement photo is not centred
 *   placeholder true for illustrative images that are not real community members
 *   credit      licence / consent note kept with the record for maintainers
 */
function portraitGalleryRecords(): array
{
    $illustrative = 'AI-generated illustrative portrait created for this project (not a real community member).';

    return [
        ['file' => 'portrait-01', 'tone' => '#e8c1ba', 'focus' => '50% 30%', 'placeholder' => true, 'credit' => $illustrative,
         'alt' => 'Smiling young woman with a short natural afro, gold hoop earrings and a rose-pink blouse'],
        ['file' => 'portrait-04', 'tone' => '#c0dbec', 'focus' => '50% 30%', 'placeholder' => true, 'credit' => $illustrative,
         'alt' => 'Woman in a grey hijab and navy blazer with her arms folded, smiling softly'],
        ['file' => 'portrait-03', 'tone' => '#dbcab2', 'focus' => '50% 30%', 'placeholder' => true, 'credit' => $illustrative,
         'alt' => 'Woman wearing glasses and a teal and orange African-print head wrap, looking confident'],
        ['file' => 'portrait-05', 'tone' => '#bbc7b6', 'focus' => '50% 30%', 'placeholder' => true, 'credit' => $illustrative,
         'alt' => 'Young woman with long braids and headphones around her neck, laughing in a mustard sweater'],
        ['file' => 'portrait-02', 'tone' => '#e9e2d0', 'focus' => '50% 30%', 'placeholder' => true, 'credit' => $illustrative,
         'alt' => 'Teenage girl with box braids holding a laptop against her chest, smiling shyly'],
        ['file' => 'portrait-07', 'tone' => '#b6d0dd', 'focus' => '50% 30%', 'placeholder' => true, 'credit' => $illustrative,
         'alt' => 'Young woman with curly natural hair in a denim jacket, laughing'],
        ['file' => 'portrait-06', 'tone' => '#ddaca6', 'focus' => '50% 30%', 'placeholder' => true, 'credit' => $illustrative,
         'alt' => 'Older woman with short grey natural hair in a cream linen shirt, smiling warmly'],
        ['file' => 'portrait-09', 'tone' => '#acb8a5', 'focus' => '50% 30%', 'placeholder' => true, 'credit' => $illustrative,
         'alt' => 'Young girl with two afro puffs in a lavender cardigan, smiling brightly'],
        ['file' => 'portrait-08', 'tone' => '#ede4d8', 'focus' => '50% 30%', 'placeholder' => true, 'credit' => $illustrative,
         'alt' => 'Woman with a sleek low bun in a burgundy turtleneck, looking poised and focused'],
        ['file' => 'portrait-10', 'tone' => '#decab1', 'focus' => '50% 30%', 'placeholder' => true, 'credit' => $illustrative,
         'alt' => 'Woman with cornrows in a high ponytail, wearing a black blazer over a coral top'],
    ];
}

/**
 * Returns renderable portrait cards with resolved image URLs.
 * Records whose required WebP files are missing are skipped, and short lists are
 * repeated (marked decorative) so the continuous ring never shows a gap.
 */
function portraitGalleryItems(): array
{
    $baseDir = APP_ROOT . '/' . PORTRAIT_ASSET_DIR;
    $items = [];

    foreach (portraitGalleryRecords() as $record) {
        $file = (string)($record['file'] ?? '');
        if (!preg_match('/^[a-z0-9][a-z0-9_-]*$/i', $file)) {
            continue;
        }
        if (!is_file("$baseDir/$file-360.webp") || !is_file("$baseDir/$file-640.webp")) {
            continue;
        }

        $tone = (string)($record['tone'] ?? '');
        $focus = (string)($record['focus'] ?? '');

        $items[] = [
            'alt'         => (string)($record['alt'] ?? ''),
            'tone'        => preg_match('/^#[0-9a-f]{3,8}$/i', $tone) ? $tone : '#f3e4e7',
            'focus'       => preg_match('/^\d{1,3}% \d{1,3}%$/', $focus) ? $focus : '50% 30%',
            'placeholder' => !empty($record['placeholder']),
            'webp'        => PORTRAIT_ASSET_DIR . "/$file-360.webp 360w, " . PORTRAIT_ASSET_DIR . "/$file-640.webp 640w",
            'avif'        => is_file("$baseDir/$file-360.avif") && is_file("$baseDir/$file-640.avif")
                ? PORTRAIT_ASSET_DIR . "/$file-360.avif 360w, " . PORTRAIT_ASSET_DIR . "/$file-640.avif 640w"
                : null,
            'src'         => PORTRAIT_ASSET_DIR . "/$file-640.webp",
            'decorative'  => false,
        ];
    }

    $unique = count($items);
    if ($unique === 0) {
        return [];
    }

    for ($i = 0; count($items) < PORTRAIT_MIN_CARDS; $i++) {
        $copy = $items[$i % $unique];
        $copy['decorative'] = true;
        $items[] = $copy;
    }

    return $items;
}

/** True when any shown portrait is an illustrative placeholder rather than an approved member photo. */
function portraitGalleryHasPlaceholders(array $items): bool
{
    foreach ($items as $item) {
        if (!empty($item['placeholder'])) {
            return true;
        }
    }
    return false;
}
