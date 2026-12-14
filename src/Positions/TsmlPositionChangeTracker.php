<?php

declare(strict_types=1);

namespace TsmlForUnity\Positions;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

use TsmlForUnity\Support\AbstractPostChangeTracker;
use TsmlForUnity\Support\PostTitle;
use Unity\Positions\Interfaces\Position;
use Unity\Positions\Interfaces\PositionChangeTracker;
use Unity\Positions\Interfaces\PositionRepository;

/**
 * Announces changes to service positions, as unity/position_*.
 *
 * @extends AbstractPostChangeTracker<Position>
 */
class TsmlPositionChangeTracker extends AbstractPostChangeTracker implements PositionChangeTracker
{
    public function __construct(private readonly PositionRepository $repository)
    {
        parent::__construct();
    }

    /** Unity's name for {@see captureOriginal()}. */
    public function captureOriginalPosition(int $postId): void
    {
        $this->captureOriginal($postId);
    }

    protected function postType(): string
    {
        return TsmlPositionFields::POST_TYPE;
    }

    protected function hookPrefix(): string
    {
        return 'unity/position';
    }

    protected function find(int $postId): ?Position
    {
        return $this->repository->findById($postId);
    }

    protected function postTitle(object $record): string
    {
        return PostTitle::encode($record->getLongName());
    }

    protected function hasChanged(object $original, object $updated): bool
    {
        return $original->getLongName() !== $updated->getLongName()
            || $original->getEmail() !== $updated->getEmail()
            || $original->getMinimumSobriety() !== $updated->getMinimumSobriety()
            || $original->getTermYears() !== $updated->getTermYears()
            || $original->getShortDescription() !== $updated->getShortDescription()
            || $original->getSummary() !== $updated->getSummary()
            || $original->getLink() !== $updated->getLink();
    }
}
