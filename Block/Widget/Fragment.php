<?php
declare(strict_types=1);

namespace KramKit\Blog\Block\Widget;

use KramKit\Blog\Block\View;

class Fragment extends View
{
    public function snippet(string $text, int $limit = 180): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
        return mb_strlen($text) > $limit ? rtrim(mb_substr($text, 0, $limit - 1)) . '…' : $text;
    }

    public function articleDate(string $date): string
    {
        return $this->formatDate(new \DateTimeImmutable($date, new \DateTimeZone('UTC')), \IntlDateFormatter::MEDIUM);
    }

    public function archiveMonth(string $period): string
    {
        return $this->_localeDate->formatDateTime(
            new \DateTimeImmutable($period . '-01', new \DateTimeZone('UTC')),
            \IntlDateFormatter::NONE,
            \IntlDateFormatter::NONE,
            null,
            'UTC',
            'LLLL yyyy'
        );
    }
}
