<?php

namespace App\Repository;

use App\Models\PortfolioItem;

/** @extends BaseRepository<PortfolioItem> */
class PortfolioItemRepository extends BaseRepository
{
    protected function model(): string
    {
        return PortfolioItem::class;
    }
}
