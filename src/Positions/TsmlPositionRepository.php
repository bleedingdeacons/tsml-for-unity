<?php

declare(strict_types=1);

namespace TsmlForUnity\Positions;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

use Exception;
use TsmlForUnity\Repositories\AbstractPostRepository;
use TsmlForUnity\Support\PostTitle;
use Unity\Positions\Interfaces\Position;
use Unity\Positions\Interfaces\PositionFactory;
use Unity\Positions\Interfaces\PositionRepository;
use function is_wp_error;
use function update_field;
use function wp_insert_post;
use function wp_update_post;

/**
 * TSML Position Repository
 *
 * @extends AbstractPostRepository<Position>
 */
class TsmlPositionRepository extends AbstractPostRepository implements PositionRepository
{
    public function __construct(private readonly PositionFactory $factory)
    {
    }

    protected function postType(): string
    {
        return TsmlPositionFields::POST_TYPE;
    }

    protected function hydrate(int $id): ?Position
    {
        return $this->factory->createFromSource($id);
    }

    public function findById(int $id): ?Position
    {
        return parent::findById($id);
    }

    public function findByValue(string $key, string $value): ?Position
    {
        return parent::findByValue($key, $value);
    }

    /**
     * {@inheritdoc}
     */
    public function save(Position $position): bool
    {
        $postId = $position->getId();

        if ($postId > 0) {
            return $this->update($position);
        }

        if (!$position->isValid()) {
            return false;
        }

        $encodedName = PostTitle::encode($position->getLongName());

        $postData = [
            'post_type' => TsmlPositionFields::POST_TYPE,
            'post_status' => 'publish',
            'post_title' => $encodedName,
            'post_content' => '',
        ];

        $result = wp_insert_post($postData, true);

        if (is_wp_error($result)) {
            return false;
        }

        $postId = $result;

        if (function_exists('update_field')) {
            update_field(TsmlPositionFields::MINIMUM_SOBRIETY, $position->getMinimumSobriety(), $postId);
            update_field(TsmlPositionFields::TERM_YEARS, $position->getTermYears(), $postId);
            update_field(TsmlPositionFields::EMAIL_ADDRESS, $position->getEmail(), $postId);
            update_field(TsmlPositionFields::LONG_NAME, $encodedName, $postId);
            update_field(TsmlPositionFields::SHORT_DESCRIPTION, $position->getShortDescription(), $postId);
            update_field(TsmlPositionFields::SUMMARY, $position->getSummary(), $postId);
        }

        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function update(Position $position): bool
    {
        $postId = $position->getId();

        if ($postId <= 0) {
            return false;
        }

        if (!$position->isValid()) {
            return false;
        }

        $encodedName = PostTitle::encode($position->getLongName());

        $postData = [
            'ID' => $postId,
            'post_title' => $encodedName,
            'post_type' => TsmlPositionFields::POST_TYPE,
            'post_status' => 'publish',
        ];

        $result = wp_update_post($postData, true);

        if (is_wp_error($result)) {
            return false;
        }

        if (function_exists('update_field')) {
            update_field(TsmlPositionFields::MINIMUM_SOBRIETY, $position->getMinimumSobriety(), $postId);
            update_field(TsmlPositionFields::TERM_YEARS, $position->getTermYears(), $postId);
            update_field(TsmlPositionFields::EMAIL_ADDRESS, $position->getEmail(), $postId);
            update_field(TsmlPositionFields::LONG_NAME, $encodedName, $postId);
            update_field(TsmlPositionFields::SHORT_DESCRIPTION, $position->getShortDescription(), $postId);
            update_field(TsmlPositionFields::SUMMARY, $position->getSummary(), $postId);
        }

        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function delete(int $id): bool
    {
        throw new Exception('Delete is not implemented');
    }
}
