<?php

declare(strict_types=1);

namespace TsmlForUnity\Positions;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

use TsmlForUnity\Support\PostTitle;
use Unity\Positions\Interfaces\PositionChangeTracker;
use Unity\Positions\Interfaces\Position;
use Unity\Positions\Interfaces\PositionRepository;
use Exception;
use function add_action;
use function do_action;
use function get_post;
use function get_post_type;
use function wp_update_post;

/**
 * Class TsmlPositionChangeTracker
 *
 * Tracks changes to positions via ACF and fires the unity/position_changing hook
 * when actual changes are detected.
 */
class TsmlPositionChangeTracker implements PositionChangeTracker
{
    private static ?Position $originalPosition = null;
    private PositionRepository $repository;

    /**
     * Constructor
     *
     * @param PositionRepository $repository Repository for accessing positions
     */
    public function __construct(PositionRepository $repository)
    {
        $this->repository = $repository;

        add_action('acf/save_post', [$this, 'captureOriginalPosition'], 1);
        add_action('acf/save_post', [$this, 'checkForChanges'], 20);
    }

    /**
     * Capture the original position before ACF makes changes
     *
     * @param int $postId The post ID being saved
     * @return void
     */
    public function captureOriginalPosition(int $postId): void
    {
        if (get_post_type($postId) !== TsmlPositionFields::POST_TYPE) {
            return;
        }

        self::$originalPosition = null;

        try {
            self::$originalPosition = $this->repository->findById($postId);

            \TsmlForUnity\Plugin::logDebug('Original position captured for post ID: ' . $postId);

            do_action('unity/position_before_save', $postId, self::$originalPosition);
        } catch (Exception $e) {
            \TsmlForUnity\Plugin::logError('Error capturing original position: ' . $e->getMessage(), ['exception' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
        }
    }

    /**
     * Check for changes after ACF has saved all fields
     *
     * @param int $postId The post ID being saved
     * @return void
     */
    public function checkForChanges(int $postId): void
    {
        if (get_post_type($postId) !== TsmlPositionFields::POST_TYPE) {
            return;
        }

        if (!self::$originalPosition) {
            \TsmlForUnity\Plugin::logDebug('No original position captured for comparison, post ID: ' . $postId);
            return;
        }

        try {
            $updatedPosition = $this->repository->findById($postId);

            if (!$updatedPosition) {
                \TsmlForUnity\Plugin::logError('Could not fetch updated position for post ID: ' . $postId);
                self::$originalPosition = null;
                return;
            }

            if ($this->hasPositionChanged(self::$originalPosition, $updatedPosition)) {
                \TsmlForUnity\Plugin::logDebug('Changes detected in position ID: ' . $postId . ', firing unity/position_changing hook');

                $post = get_post($postId);
                $encodedName = PostTitle::encode($updatedPosition->getLongName());
                if ($post && $post->post_title !== $encodedName) {
                    wp_update_post([
                        'ID' => $postId,
                        'post_title' => $encodedName
                    ]);
                }

                do_action('unity/position_changing', $updatedPosition, self::$originalPosition);
            } else {
                \TsmlForUnity\Plugin::logDebug('No changes detected in position ID: ' . $postId);
            }

            do_action('unity/position_changed', $postId, $updatedPosition, self::$originalPosition);

            self::$originalPosition = null;
        } catch (Exception $e) {
            self::$originalPosition = null;
            \TsmlForUnity\Plugin::logError('Error checking for position changes: ' . $e->getMessage(), ['exception' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
        }
    }

    /**
     * Check if a position has changed by comparing its properties
     *
     * @param Position $originalPosition The original position before changes
     * @param Position $updatedPosition The updated position after changes
     * @return bool True if the position has changed, false otherwise
     */
    private function hasPositionChanged(Position $originalPosition, Position $updatedPosition): bool
    {
        if ($originalPosition->getLongName() !== $updatedPosition->getLongName()) {
            return true;
        }

        if ($originalPosition->getEmail() !== $updatedPosition->getEmail()) {
            return true;
        }

        if ($originalPosition->getMinimumSobriety() !== $updatedPosition->getMinimumSobriety()) {
            return true;
        }

        if ($originalPosition->getTermYears() !== $updatedPosition->getTermYears()) {
            return true;
        }

        if ($originalPosition->getShortDescription() !== $updatedPosition->getShortDescription()) {
            return true;
        }

        if ($originalPosition->getSummary() !== $updatedPosition->getSummary()) {
            return true;
        }

        if ($originalPosition->getLink() !== $updatedPosition->getLink()) {
            return true;
        }

        return false;
    }
}
