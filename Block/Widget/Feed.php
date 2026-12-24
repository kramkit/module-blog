<?php
declare(strict_types=1);

namespace KramKit\Blog\Block\Widget;

use KramKit\Blog\Model\Widget\Type;

class Feed extends Placement
{
    protected const TYPE = Type::Feed;
}
