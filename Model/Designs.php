<?php
declare(strict_types=1);

namespace KramKit\Blog\Model;

/**
 * An edition specifies its reading cover and the repeating sequence of listing card treatments.
 * CSS sets the geometry. The sequence controls which media and metadata are emitted.
 */
final class Designs
{
    /** @return array<string, array{label: \Magento\Framework\Phrase, cover: string, cards: list<string>}> */
    public static function all(): array
    {
        return [
            'journal' => ['label' => __('Journal with lead story'), 'cover' => 'classic', 'cards' => ['story']],
            'grid' => ['label' => __('Card grid'), 'cover' => 'classic', 'cards' => ['story']],
            'list' => ['label' => __('Reading list'), 'cover' => 'classic', 'cards' => ['story']],
            'broadsheet' => [
                'label' => __('Broadsheet'), 'cover' => 'rule', 'cards' => ['feature', 'brief', 'brief']
            ],
            'gallery' => ['label' => __('Portrait gallery'), 'cover' => 'portrait', 'cards' => ['portrait']],
            'contact-sheet' => [
                'label' => __('Contact sheet'), 'cover' => 'framed', 'cards' => ['caption']
            ],
            'lookbook' => [
                'label' => __('Lookbook'), 'cover' => 'split', 'cards' => ['split', 'split']
            ],
            'longform' => ['label' => __('Longform'), 'cover' => 'centered', 'cards' => ['folio']],
            'notebook' => ['label' => __('Notebook'), 'cover' => 'note', 'cards' => ['inset']],
            'atlas' => [
                'label' => __('Atlas'), 'cover' => 'panoramic', 'cards' => ['banner', 'story', 'story']
            ],
            'digest' => [
                'label' => __('Digest'), 'cover' => 'rule', 'cards' => ['story', 'story', 'brief', 'brief', 'brief']
            ],
            'index' => ['label' => __('Article index'), 'cover' => 'centered', 'cards' => ['title']],
            'timeline' => ['label' => __('Publication timeline'), 'cover' => 'note', 'cards' => ['dated']],
            'reading-room' => [
                'label' => __('Reading room'), 'cover' => 'centered', 'cards' => ['essay', 'brief', 'brief']
            ],
            'panorama' => [
                'label' => __('Panorama'), 'cover' => 'panoramic', 'cards' => ['banner', 'banner']
            ],
            'collections' => [
                'label' => __('Collections'), 'cover' => 'split', 'cards' => ['split', 'inset', 'inset', 'inset']
            ],
            'periodical' => [
                'label' => __('Periodical'), 'cover' => 'framed', 'cards' => ['portrait', 'essay', 'portrait']
            ],
            'wire' => ['label' => __('News wire'), 'cover' => 'rule', 'cards' => ['brief']],
            'strips' => [
                'label' => __('Editorial strips'), 'cover' => 'panoramic', 'cards' => ['strip', 'strip', 'strip', 'split']
            ],
            'mosaic' => [
                'label' => __('Mosaic'), 'cover' => 'framed', 'cards' => ['feature', 'story', 'story', 'caption', 'caption']
            ],
            'bulletin' => [
                'label' => __('Bulletin board'), 'cover' => 'note', 'cards' => ['inset', 'brief', 'inset', 'brief']
            ],
            'cabinet' => ['label' => __('Print cabinet'), 'cover' => 'framed', 'cards' => ['print']],
            'dispatch' => ['label' => __('Dispatches'), 'cover' => 'note', 'cards' => ['dated']],
            'folio' => ['label' => __('Field folio'), 'cover' => 'portrait', 'cards' => ['folio', 'inset']],
            'essays' => ['label' => __('Essay shelf'), 'cover' => 'centered', 'cards' => ['essay']],
            'cover-story' => [
                'label' => __('Cover story'), 'cover' => 'panoramic', 'cards' => ['feature', 'brief', 'brief', 'brief', 'brief']
            ],
            'postcards' => [
                'label' => __('Postcards'), 'cover' => 'split', 'cards' => ['postcard', 'postcard']
            ],
            'almanac' => [
                'label' => __('Almanac'), 'cover' => 'rule', 'cards' => ['dated', 'dated', 'inset']
            ],
        ];
    }

    /** @return array{key: string, label: \Magento\Framework\Phrase, cover: string, cards: list<string>} */
    public static function resolve(string $key): array
    {
        $designs = self::all();
        $key = isset($designs[$key]) ? $key : 'journal';
        return ['key' => $key] + $designs[$key];
    }

    public static function hasMedia(string $style): bool
    {
        return !in_array($style, ['brief', 'dated', 'essay', 'title'], true);
    }

    /**
     * Build successive spreads in result order without changing pagination or ranking.
     *
     * @return list<list<array{post: array, style: string}>>
     */
    public static function spreads(array $articles, array $cardStyles): array
    {
        $size = count($cardStyles);
        if ($size === 1) {
            return [array_map(
                static fn (array $post): array => ['post' => $post, 'style' => $cardStyles[0]],
                $articles
            )];
        }

        return array_map(
            static fn (array $spread): array => array_map(
                static fn (array $post, string $style): array => ['post' => $post, 'style' => $style],
                $spread,
                array_slice($cardStyles, 0, count($spread))
            ),
            array_chunk($articles, $size)
        );
    }
}
