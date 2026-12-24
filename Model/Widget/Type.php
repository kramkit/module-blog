<?php
declare(strict_types=1);

namespace KramKit\Blog\Model\Widget;

use Magento\Framework\Phrase;

enum Type: string
{
    case Hero = 'hero';
    case Headlines = 'headlines';
    case Series = 'series';
    case Curated = 'curated';
    case Author = 'author';
    case Categories = 'categories';
    case Topics = 'topics';
    case Archive = 'archive';
    case Search = 'search';
    case Feed = 'feed';
    case Discussion = 'discussion';
    case Shop = 'shop';

    public function title(): Phrase
    {
        return match ($this) {
            self::Hero => __('Featured article'),
            self::Headlines => __('Blog headlines'),
            self::Series => __('In this series'),
            self::Curated => __('Editor’s picks'),
            self::Author => __('Author spotlight'),
            self::Categories => __('Blog categories'),
            self::Topics => __('Explore topics'),
            self::Archive => __('From the archive'),
            self::Search => __('Search articles'),
            self::Feed => __('Follow the blog'),
            self::Discussion => __('Recent discussion'),
            self::Shop => __('Shop the guide')
        };
    }

    /** @return array{int, int} Default limit and upper bound. */
    public function limits(): array
    {
        return match ($this) {
            self::Headlines => [5, 12],
            self::Series => [8, 12],
            self::Author => [3, 12],
            self::Categories => [12, 24],
            self::Topics => [12, 24],
            self::Archive => [6, 24],
            self::Discussion, self::Shop => [4, 12],
            default => [1, 1]
        };
    }

    public function flag(): ?string
    {
        return match ($this) {
            self::Feed => 'feed',
            self::Discussion => 'comments',
            self::Shop => 'products',
            default => null
        };
    }

    public function usesTerm(): bool
    {
        return in_array($this, [self::Hero, self::Headlines, self::Series, self::Author], true);
    }
}
