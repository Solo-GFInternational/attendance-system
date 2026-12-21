<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Festive themes an admin can switch on for the whole system
 * (Theme page, admin only). A theme only decorates: the tablet header band,
 * a greeting, and accent colours. Action colours (Sign In green, Sign Out red,
 * Returning blue) and the Emergency Roll Call page never change.
 *
 * The CSS for the active theme is written by partials/festive-theme.
 */
class FestiveTheme
{
    public const SETTING = 'festive_theme';

    public const DEFAULT = 'professional';

    /** The admin's own theme: photo, greeting and colour set on the Theme page. */
    public const CUSTOM = 'custom';

    public const CUSTOM_SETTING = 'festive_custom';

    public const CUSTOM_DEFAULTS = [
        'greeting' => 'Welcome to Goodman Fielder',
        'color' => '#1f5fd6',
        'photo' => null,
    ];

    /** Stored photo names look like custom-<20 hex>.jpg (see CustomThemePhoto). */
    public const PHOTO_PATTERN = 'custom-[a-f0-9]{20}\.jpg';

    /** Moving celebration effects (snow, fireworks, confetti...): '1' on (default), '0' off. */
    public const EFFECTS_SETTING = 'festive_effects';

    /**
     * Celebration layer for each festive theme (see partials/festive-theme):
     *   bunting   string of flags / lights / garland across the top of the header band
     *   layers    moving decorations in the header band:
     *               motion  fall | rise | twinkle | fireworks
     *               glyphs  characters or emoji to draw (fall / twinkle), or none for
     *                       coloured confetti pieces / glowing embers
     *               images  optional (fall): pictures under public/ to draw instead,
     *                       for things with no emoji (e.g. the tagimoucia)
     *               count   how many on the tablet welcome screen (fewer elsewhere)
     *   confetti  colours of the confetti burst when someone is recognised or signs in
     */
    private const CELEBRATIONS = [
        'christmas' => [
            'bunting' => ['style' => 'lights', 'colors' => ['#ef4444', '#22c55e', '#facc15', '#60a5fa']],
            'layers' => [
                ['motion' => 'fall', 'glyphs' => ['❄', '❅', '❆', '•'], 'colors' => ['#ffffff'], 'count' => 30, 'size' => [10, 26], 'speed' => [8, 16]],
                ['motion' => 'twinkle', 'glyphs' => ['✦'], 'colors' => ['#fde68a'], 'count' => 8, 'size' => [10, 16], 'speed' => [2, 4]],
            ],
            'confetti' => ['#dc2626', '#16a34a', '#facc15', '#ffffff'],
        ],
        'new_year' => [
            'bunting' => ['style' => 'flags', 'colors' => ['#f2c94c', '#e5e7eb', '#c084fc', '#f2c94c']],
            'layers' => [
                ['motion' => 'fireworks', 'glyphs' => [], 'colors' => ['#f2c94c', '#f472b6', '#60a5fa', '#34d399', '#ffffff'], 'count' => 4, 'size' => [70, 130], 'speed' => [2.4, 3.4]],
                ['motion' => 'fall', 'glyphs' => [], 'colors' => ['#f2c94c', '#ffffff', '#fde68a'], 'count' => 22, 'size' => [6, 10], 'speed' => [7, 13]],
            ],
            'confetti' => ['#f2c94c', '#ffffff', '#f472b6', '#60a5fa', '#c084fc'],
        ],
        'easter' => [
            'bunting' => ['style' => 'flags', 'colors' => ['#f9a8d4', '#fde68a', '#a7f3d0', '#c4b5fd', '#93c5fd', '#fde68a']],
            'layers' => [
                ['motion' => 'fall', 'glyphs' => ['🥚', '🌸', '🐣', '🌷'], 'colors' => ['#ffffff'], 'count' => 12, 'size' => [16, 28], 'speed' => [10, 18]],
                ['motion' => 'fall', 'glyphs' => [], 'colors' => ['#f9a8d4', '#fde68a', '#a7f3d0', '#c4b5fd'], 'count' => 16, 'size' => [6, 10], 'speed' => [8, 14]],
            ],
            'confetti' => ['#f9a8d4', '#fde68a', '#a7f3d0', '#c4b5fd', '#93c5fd'],
        ],
        'diwali' => [
            'bunting' => ['style' => 'garland', 'colors' => ['#f97316', '#facc15']],
            'layers' => [
                ['motion' => 'rise', 'glyphs' => [], 'colors' => ['#fbbf24', '#fb923c', '#fde68a'], 'count' => 26, 'size' => [4, 8], 'speed' => [6, 11]],
                ['motion' => 'twinkle', 'glyphs' => ['✦', '✧'], 'colors' => ['#fde68a', '#fbbf24'], 'count' => 14, 'size' => [10, 20], 'speed' => [1.8, 3.6]],
            ],
            'confetti' => ['#f97316', '#facc15', '#ec4899', '#fde68a', '#dc2626'],
        ],
        'eid' => [
            'bunting' => ['style' => 'lanterns', 'colors' => ['#f2c94c', '#2dd4bf']],
            'layers' => [
                ['motion' => 'twinkle', 'glyphs' => ['✦', '✧', '★'], 'colors' => ['#f2c94c', '#fde68a', '#ffffff'], 'count' => 26, 'size' => [8, 20], 'speed' => [2, 4.5]],
                ['motion' => 'fall', 'glyphs' => ['✦'], 'colors' => ['#f2c94c'], 'count' => 8, 'size' => [8, 12], 'speed' => [10, 16]],
            ],
            'confetti' => ['#f2c94c', '#2dd4bf', '#ffffff', '#0f766e'],
        ],
        'fiji_day' => [
            // Colours of the Fiji flag: light blue, white, red, navy.
            'bunting' => ['style' => 'flags', 'colors' => ['#68bfe5', '#ffffff', '#ce1126', '#002868']],
            'layers' => [
                // Tagimoucia (the national flower) most, then frangipani, then a couple of hibiscus.
                ['motion' => 'fall', 'glyphs' => [], 'images' => ['images/flowers/tagimoucia.svg'], 'colors' => ['#ffffff'], 'count' => 8, 'size' => [24, 34], 'speed' => [11, 18]],
                ['motion' => 'fall', 'glyphs' => [], 'images' => ['images/flowers/frangipani.svg'], 'colors' => ['#ffffff'], 'count' => 5, 'size' => [20, 28], 'speed' => [10, 16]],
                ['motion' => 'fall', 'glyphs' => ['🌺'], 'colors' => ['#ffffff'], 'count' => 2, 'size' => [18, 26], 'speed' => [10, 17]],
                ['motion' => 'fall', 'glyphs' => [], 'colors' => ['#68bfe5', '#ffffff', '#ce1126', '#fde68a'], 'count' => 20, 'size' => [6, 10], 'speed' => [7, 13]],
            ],
            'confetti' => ['#68bfe5', '#ffffff', '#ce1126', '#002868', '#fde68a'],
        ],
    ];

    /**
     * hero       header band gradient (white text sits on it in both light and dark mode)
     * accent     accent colour on light pages / on dark pages
     * soft       tint of the accent for backgrounds, light / dark
     * pattern    decoration drawn over the band: SVG shapes on a 120 x 120 tile
     * flag       optional flag on a pole on the tablet welcome screen: path of an SVG
     *            under public/ (2:1, like the Fiji flag); it waves when moving effects are on
     */
    private const THEMES = [
        'professional' => [
            'name' => 'Professional',
            'emoji' => '💼',
            'greeting' => null,
            'description' => 'The standard Goodman Fielder look. Use this for everyday.',
            'hero' => 'linear-gradient(180deg, #0f1f3d 0%, #16294f 100%)',
            'accent' => ['#1f5fd6', '#4d8dff'],
            'soft' => ['#eaf1fd', 'rgba(80, 140, 255, .14)'],
            'pattern' => null,
        ],
        'christmas' => [
            'name' => 'Christmas',
            'emoji' => '🎄',
            'greeting' => 'Merry Christmas from Goodman Fielder',
            'description' => 'Evergreen and berry red with Christmas lights and falling snow.',
            'hero' => 'linear-gradient(135deg, #0f3d26 0%, #14532d 45%, #7f1d1d 100%)',
            'accent' => ['#b91c1c', '#f87171'],
            'soft' => ['#fdecec', 'rgba(248, 113, 113, .15)'],
            'pattern' => '<g fill="none" stroke="#fff" stroke-width="1.6" stroke-linecap="round" opacity=".22"><path d="M30 18v24M18 30h24M21.5 21.5l17 17M38.5 21.5l-17 17"/><path d="M90 70v20M80 80h20M83 73l14 14M97 73l-14 14"/></g><g fill="#fff" opacity=".25"><circle cx="70" cy="22" r="2"/><circle cx="104" cy="40" r="1.5"/><circle cx="18" cy="96" r="2"/><circle cx="52" cy="104" r="1.5"/></g>',
        ],
        'new_year' => [
            'name' => 'New Year',
            'emoji' => '🎆',
            'greeting' => 'Happy New Year from Goodman Fielder',
            'description' => 'Midnight blue and gold with fireworks and confetti.',
            'hero' => 'linear-gradient(135deg, #0b0f1f 0%, #1c1f3d 55%, #4a3a0c 100%)',
            'accent' => ['#a16207', '#f2c94c'],
            'soft' => ['#fdf6e0', 'rgba(242, 201, 76, .15)'],
            'pattern' => '<g fill="#f2c94c" opacity=".35"><path d="M28 14l3 11 11 3-11 3-3 11-3-11-11-3 11-3z"/><path d="M92 66l2 7 7 2-7 2-2 7-2-7-7-2 7-2z"/></g><g fill="#fff" opacity=".3"><circle cx="76" cy="24" r="1.6"/><circle cx="104" cy="104" r="1.4"/><circle cx="20" cy="88" r="1.6"/><circle cx="56" cy="62" r="1.2"/></g>',
        ],
        'easter' => [
            'name' => 'Easter',
            'emoji' => '🐣',
            'greeting' => 'Happy Easter from Goodman Fielder',
            'description' => 'Soft purple and spring green with bunting, Easter eggs and blossoms.',
            'hero' => 'linear-gradient(135deg, #3f2470 0%, #6b46c1 55%, #2f855a 100%)',
            'accent' => ['#6b46c1', '#b794f4'],
            'soft' => ['#f1ecfb', 'rgba(183, 148, 244, .15)'],
            'pattern' => '<g fill="none" stroke="#fff" stroke-width="1.6" opacity=".25"><ellipse cx="30" cy="34" rx="10" ry="13"/><path d="M21 33q4.5-4 9 0t9 0"/><ellipse cx="90" cy="86" rx="9" ry="12"/><path d="M82 88q4-3.5 8 0t8 0"/></g><g fill="#fde68a" opacity=".35"><circle cx="78" cy="26" r="2.2"/><circle cx="24" cy="94" r="2"/><circle cx="106" cy="46" r="1.6"/></g>',
        ],
        'diwali' => [
            'name' => 'Diwali',
            'emoji' => '🪔',
            'greeting' => 'Happy Diwali from Goodman Fielder',
            'description' => 'Deep maroon with a marigold garland, diyas and glowing sparks.',
            'hero' => 'linear-gradient(135deg, #4a0d22 0%, #8a1c1c 50%, #c2410c 100%)',
            'accent' => ['#c2410c', '#fb923c'],
            'soft' => ['#fff1e6', 'rgba(251, 146, 60, .15)'],
            'pattern' => '<g opacity=".4"><path d="M18 40q12 10 24 0z" fill="#fbbf24"/><path d="M30 37q-4-6 0-13q4 7 0 13z" fill="#fde68a"/><path d="M78 96q12 10 24 0z" fill="#fbbf24"/><path d="M90 93q-4-6 0-13q4 7 0 13z" fill="#fde68a"/></g><g fill="none" stroke="#fde68a" stroke-width="1.2" opacity=".25"><circle cx="88" cy="30" r="9"/><circle cx="88" cy="30" r="4"/><circle cx="28" cy="92" r="7"/></g>',
        ],
        'eid' => [
            'name' => 'Eid',
            'emoji' => '🌙',
            'greeting' => 'Eid Mubarak from Goodman Fielder',
            'description' => 'Emerald green and gold with lanterns and twinkling stars.',
            'hero' => 'linear-gradient(135deg, #052e2b 0%, #0f5c4d 55%, #14532d 100%)',
            'accent' => ['#0f766e', '#2dd4bf'],
            'soft' => ['#e6f6f3', 'rgba(45, 212, 191, .14)'],
            'pattern' => '<g fill="#f2c94c" opacity=".35"><path d="M36 16a14 14 0 1 0 10 24a11 11 0 1 1-10-24z"/><path d="M96 70a10 10 0 1 0 7 17a8 8 0 1 1-7-17z"/><path d="M78 22l1.8 4.2 4.5.4-3.4 3 1 4.4-3.9-2.3-3.9 2.3 1-4.4-3.4-3 4.5-.4z"/><path d="M26 86l1.4 3.2 3.4.3-2.6 2.3.8 3.3-3-1.8-3 1.8.8-3.3-2.6-2.3 3.4-.3z"/></g>',
        ],
        'fiji_day' => [
            'name' => 'Fiji Day',
            'emoji' => '🌺', // not the flag emoji: Windows shows flags as plain letters ("FJ")
            'greeting' => 'Happy Fiji Day from Goodman Fielder',
            'description' => 'Pacific blues, a waving Fiji flag, flag-colour bunting and falling tagimoucia, frangipani and hibiscus for 10 October.',
            'hero' => 'linear-gradient(135deg, #0b2a5b 0%, #0e5a8a 55%, #2f9fd6 100%)',
            'accent' => ['#0e7bb8', '#5cc3f0'],
            'soft' => ['#e6f4fb', 'rgba(92, 195, 240, .15)'],
            'pattern' => '<g fill="none" stroke="#fff" stroke-width="1.6" stroke-linecap="round" opacity=".22"><path d="M0 30q15-10 30 0t30 0 30 0 30 0"/><path d="M0 90q15-10 30 0t30 0 30 0 30 0"/></g><g fill="#fff" opacity=".28"><path d="M60 52l1.6 3.6 3.9.4-2.9 2.6.8 3.8-3.4-2-3.4 2 .8-3.8-2.9-2.6 3.9-.4z"/><circle cx="20" cy="60" r="1.6"/><circle cx="100" cy="60" r="1.6"/></g>',
            // Official flag artwork (public domain, Wikimedia Commons "Flag_of_Fiji.svg").
            'flag' => 'images/flags/fiji.svg',
        ],
    ];

    /** @return array<string, array> every theme, keyed by its id, in display order */
    public static function all(): array
    {
        $themes = [];

        foreach (self::definitions() as $key => $theme) {
            $themes[$key] = self::shape($key, $theme);
        }

        return $themes;
    }

    public static function keys(): array
    {
        return array_keys(self::THEMES + [self::CUSTOM => true]);
    }

    /** Read once per request: the header, nav and styles all ask for it. */
    private static ?string $currentKey = null;

    private static ?array $custom = null;

    public static function currentKey(): string
    {
        if (self::$currentKey === null) {
            $key = Setting::value(self::SETTING, self::DEFAULT);
            self::$currentKey = in_array($key, self::keys(), true) ? $key : self::DEFAULT;
        }

        return self::$currentKey;
    }

    public static function save(string $key, ?\App\Models\User $by = null): void
    {
        Setting::put(self::SETTING, $key, $by);
        self::$currentKey = null;
    }

    /** The saved Custom theme settings, with defaults filled in. */
    public static function customSettings(): array
    {
        if (self::$custom === null) {
            $saved = json_decode((string) Setting::value(self::CUSTOM_SETTING), true);
            $saved = is_array($saved) ? array_intersect_key($saved, self::CUSTOM_DEFAULTS) : [];
            $custom = array_merge(self::CUSTOM_DEFAULTS, $saved);

            // Never trust stored values blindly: they end up inside CSS.
            if (! is_string($custom['color']) || ! preg_match('/^#[0-9a-fA-F]{6}$/', $custom['color'])) {
                $custom['color'] = self::CUSTOM_DEFAULTS['color'];
            }

            if (! is_string($custom['photo']) || ! preg_match('/^' . self::PHOTO_PATTERN . '$/', $custom['photo'])) {
                $custom['photo'] = null;
            }

            $custom['greeting'] = is_string($custom['greeting']) && trim($custom['greeting']) !== ''
                ? trim($custom['greeting'])
                : self::CUSTOM_DEFAULTS['greeting'];

            self::$custom = $custom;
        }

        return self::$custom;
    }

    public static function saveCustom(array $settings, ?\App\Models\User $by = null): void
    {
        Setting::put(self::CUSTOM_SETTING, json_encode(array_intersect_key($settings, self::CUSTOM_DEFAULTS)), $by);
        self::$custom = null;
    }

    private static ?bool $effects = null;

    /** Moving effects on? On unless an admin switched them off. */
    public static function effectsEnabled(): bool
    {
        if (self::$effects === null) {
            self::$effects = (string) Setting::value(self::EFFECTS_SETTING, '1') !== '0';
        }

        return self::$effects;
    }

    public static function saveEffects(bool $on, ?\App\Models\User $by = null): void
    {
        Setting::put(self::EFFECTS_SETTING, $on ? '1' : '0', $by);
        self::$effects = null;
    }

    /** For long-running processes and tests: read the settings again next time. */
    public static function forget(): void
    {
        self::$currentKey = null;
        self::$custom = null;
        self::$effects = null;
    }

    public static function current(): array
    {
        $key = self::currentKey();

        return self::shape($key, self::definitions()[$key]);
    }

    private static function definitions(): array
    {
        return self::THEMES + [self::CUSTOM => self::customDefinition()];
    }

    private static function customDefinition(): array
    {
        $custom = self::customSettings();
        $color = strtolower($custom['color']);
        $photoUrl = $custom['photo'] ? route('theme.photo', $custom['photo'], false) : null;

        return [
            'name' => 'Custom',
            'emoji' => '',
            'greeting' => $custom['greeting'],
            'description' => 'Your own photo, greeting and colour, set below.',
            // A dark wash over the photo keeps the white header text readable on any picture.
            'hero' => $photoUrl
                ? "linear-gradient(180deg, rgba(10, 18, 35, .45) 0%, rgba(10, 18, 35, .72) 100%), url(\"{$photoUrl}\")"
                : "linear-gradient(135deg, #0f1f3d 0%, {$color} 100%)",
            'accent' => [$color, self::mixWithWhite($color, .45)],
            'soft' => [$color . '1f', $color . '33'],
            'pattern' => null,
            'photo' => $custom['photo'],
            'photoUrl' => $photoUrl,
            'color' => $color,
            'celebration' => [
                'bunting' => ['style' => 'flags', 'colors' => [$color, '#ffffff', self::mixWithWhite($color, .45), '#f2c94c']],
                'layers' => [
                    ['motion' => 'fall', 'glyphs' => [], 'colors' => [$color, self::mixWithWhite($color, .45), '#ffffff', '#f2c94c'], 'count' => 26, 'size' => [6, 11], 'speed' => [7, 13]],
                    ['motion' => 'twinkle', 'glyphs' => ['✦'], 'colors' => ['#ffffff', '#fde68a'], 'count' => 10, 'size' => [10, 16], 'speed' => [2, 4]],
                ],
                'confetti' => [$color, self::mixWithWhite($color, .45), '#ffffff', '#f2c94c'],
            ],
        ];
    }

    /**
     * Bunting across the top of the header band, as a 120 x 34 tile that
     * repeats sideways: a drooping string with flags, lights, marigolds or lanterns.
     */
    private static function buntingSvg(array $bunting): string
    {
        $colors = array_values($bunting['colors']);
        $color = fn (int $i) => $colors[$i % count($colors)];
        // The string droops from y=3 at the tile edges to y=13 in the middle.
        $y = fn (float $x) => (function (float $t) {
            return (1 - $t) ** 2 * 3 + 2 * (1 - $t) * $t * 23 + $t ** 2 * 3;
        })($x / 120);
        $f = fn (float $n) => rtrim(rtrim(number_format($n, 1, '.', ''), '0'), '.');

        $svg = '<path d="M0 3Q60 23 120 3" fill="none" stroke="#fff" stroke-opacity=".55" stroke-width="1.2"/>';

        switch ($bunting['style']) {
            case 'lights':
                foreach ([15, 45, 75, 105] as $i => $x) {
                    $top = $y($x);
                    $svg .= '<circle cx="' . $x . '" cy="' . $f($top + 8) . '" r="8" fill="' . $color($i) . '" opacity=".28"/>'
                        . '<rect x="' . ($x - 2) . '" y="' . $f($top) . '" width="4" height="3.5" rx="1" fill="#1f2937"/>'
                        . '<ellipse cx="' . $x . '" cy="' . $f($top + 8.5) . '" rx="3.6" ry="5.4" fill="' . $color($i) . '"/>';
                }
                break;

            case 'garland':
                foreach (range(0, 11) as $i) {
                    $x = 5 + $i * 10;
                    $svg .= '<circle cx="' . $x . '" cy="' . $f($y($x) + 1) . '" r="5.2" fill="' . $color($i) . '"/>'
                        . '<circle cx="' . $x . '" cy="' . $f($y($x) + 1) . '" r="1.8" fill="#9a3412" opacity=".55"/>';
                }
                // A hanging marigold string in the middle of each droop.
                $svg .= '<path d="M60 18v8" stroke="#fde68a" stroke-width="1"/><circle cx="60" cy="28" r="3.6" fill="' . $color(0) . '"/>';
                break;

            case 'lanterns':
                foreach ([30, 90] as $i => $x) {
                    $top = $y($x);
                    $svg .= '<path d="M' . $x . ' ' . $f($top) . 'v5" stroke="#fde68a" stroke-width="1"/>'
                        . '<circle cx="' . $x . '" cy="' . $f($top + 14) . '" r="11" fill="' . $color($i) . '" opacity=".22"/>'
                        . '<rect x="' . ($x - 3.5) . '" y="' . $f($top + 5) . '" width="7" height="2.5" rx="1" fill="#fde68a"/>'
                        . '<path d="M' . ($x - 5) . ' ' . $f($top + 8) . 'h10l-1.5 12h-7z" fill="' . $color($i) . '"/>'
                        . '<rect x="' . ($x - 2) . '" y="' . $f($top + 11) . '" width="4" height="6" rx="1" fill="#fff7d6" opacity=".85"/>';
                }
                break;

            default: // flags
                foreach ([15, 45, 75, 105] as $i => $x) {
                    $top = $y($x) - .5;
                    $svg .= '<path d="M' . ($x - 10) . ' ' . $f($top) . 'h20l-10 16z" fill="' . $color($i) . '"/>';
                }
        }

        return $svg;
    }

    /** Lighter version of a colour, so a dark accent still reads on dark pages. */
    private static function mixWithWhite(string $hex, float $amount): string
    {
        $channels = array_map('hexdec', str_split(ltrim($hex, '#'), 2));

        return '#' . implode('', array_map(
            fn ($c) => str_pad(dechex((int) round($c + (255 - $c) * $amount)), 2, '0', STR_PAD_LEFT),
            $channels
        ));
    }

    private static function shape(string $key, array $theme): array
    {
        $celebration = $theme['celebration'] ?? self::CELEBRATIONS[$key] ?? null;

        // Picture paths become full URLs (the app may live in a subfolder).
        if ($celebration) {
            foreach ($celebration['layers'] as $i => $layer) {
                if (! empty($layer['images'])) {
                    $celebration['layers'][$i]['images'] = array_map(fn ($path) => asset($path), $layer['images']);
                }
            }
        }

        return $theme + [
            'key' => $key,
            'isFestive' => $key !== self::DEFAULT,
            // CSS background-image value for the pattern tile, or null.
            'patternUrl' => $theme['pattern']
                ? self::svgUrl(120, 120, $theme['pattern'])
                : null,
            'celebration' => $celebration,
            // CSS background-image value for the flag, or null.
            'flagUrl' => ! empty($theme['flag'])
                ? 'url("' . asset($theme['flag']) . '")'
                : null,
            // CSS background-image value for the bunting tile (120 x 34), or null.
            'buntingUrl' => $celebration
                ? self::svgUrl(120, 34, self::buntingSvg($celebration['bunting']))
                : null,
        ];
    }

    private static function svgUrl(int $width, int $height, string $content): string
    {
        return 'url("data:image/svg+xml,' . rawurlencode(
            '<svg xmlns="http://www.w3.org/2000/svg" width="' . $width . '" height="' . $height . '" viewBox="0 0 ' . $width . ' ' . $height . '">' . $content . '</svg>'
        ) . '")';
    }
}
