<?php

declare(strict_types=1);

namespace TsmlForUnity\Tests\Support;

use BleedingDeacons\WpMocks\WpState;

use function Brain\Monkey\Actions\expectAdded;
use function Brain\Monkey\Actions\expectDone;
use function Brain\Monkey\Filters\expectAdded as expectFilterAdded;

/**
 * Runs a save, or a removal, through whatever callbacks have been hooked to it.
 *
 * Brain Monkey records add_action() but never calls what was added, so a spec
 * that calls a tracker's methods itself only shows that they work in the order
 * the spec chose. This calls them in WordPress's order and by priority, with
 * ACF writing its fields where ACF does: on acf/save_post at 10, after the
 * post's status has already changed.
 *
 * Build it before the object under test, or that object's hooks are missed.
 */
final class PostLifecycle
{
    /** When ACF writes the submitted fields, on acf/save_post. */
    private const ACF_WRITES_AT = 10;

    /** When 12 Step Meeting List stores the meeting form's group, on post_updated. */
    private const MEETING_FORM_WRITES_AT = 10;

    private const ACTIONS = [
        'pre_post_update',
        'transition_post_status',
        'post_updated',
        'acf/save_post',
        'wp_trash_post',
        'before_delete_post',
    ];

    private const FILTERS = ['add_post_metadata', 'update_post_metadata', 'delete_post_metadata'];

    /** @var array<string, list<array{callable, int, int}>> */
    private array $callbacks = [];

    /** @var list<array<int, mixed>> Each announcement: its name, then its arguments. */
    public array $announced = [];

    /** An action one of whose listeners throws. */
    public string $failsOn = '';

    /** @param list<string> $announcements The actions to record */
    public function __construct(array $announcements)
    {
        foreach ([...self::ACTIONS, ...self::FILTERS] as $hook) {
            $expectation = in_array($hook, self::FILTERS, true) ? expectFilterAdded($hook) : expectAdded($hook);
            $expectation->zeroOrMoreTimes()->whenHappen(
                function (callable $callback, int $priority = 10, int $args = 1) use ($hook): void {
                    $this->callbacks[$hook][] = [$callback, $priority, $args];
                }
            );
        }

        foreach ($announcements as $action) {
            expectDone($action)->zeroOrMoreTimes()->whenHappen(function (mixed ...$args) use ($action): void {
                $this->announced[] = [$action, ...$args];

                if ($action === $this->failsOn) {
                    throw new \Exception('a listener failed');
                }
            });
        }
    }

    /**
     * Submit the post's edit form.
     *
     * @param callable(): void $write Stores the submitted ACF fields
     * @param callable(): void|null $update Stores what WordPress keeps on the post itself, such as its title
     */
    public function submit(
        int $id,
        string $type,
        callable $write,
        string $from = 'publish',
        string $to = 'publish',
        ?callable $update = null
    ): void {
        $this->updatePost($id, $type, $update, $from, $to);
        $this->run('acf/save_post', [$id], [$write, self::ACF_WRITES_AT, 0]);
    }

    /**
     * Update the post without a form, as wp_update_post() does.
     *
     * @param callable(): void|null $update Stores the new post
     */
    public function updatePost(
        int $id,
        string $type,
        ?callable $update = null,
        string $from = 'publish',
        string $to = 'publish'
    ): void {
        $this->run('pre_post_update', [$id, []]);

        if ($update !== null) {
            $update();
        }

        $post = self::post($id, $type);
        $this->run('transition_post_status', [$to, $from, $post]);
        $this->run('post_updated', [$id, $post, $post]);
    }

    /**
     * Submit 12 Step Meeting List's meeting form.
     *
     * @param callable(): void $store Stores the meeting's group, as that plugin does
     */
    public function submitMeeting(int $id, callable $store): void
    {
        $post = self::post($id, 'tsml_meeting');
        $this->run('pre_post_update', [$id, []]);
        $this->run('post_updated', [$id, $post, $post], [$store, self::MEETING_FORM_WRITES_AT, 0]);
        $this->run('acf/save_post', [$id]);
    }

    /** Store one meta value, after the filter that could have prevented it. */
    public function writeMeta(int $id, string $key, mixed $value): void
    {
        $this->run('update_post_metadata', [null, $id, $key, $value, '']);
        WpState::$postMeta[$id][$key] = $value;
    }

    /** Move the post to the bin. */
    public function trash(int $id, string $type): void
    {
        $this->run('wp_trash_post', [$id, 'publish']);
        $this->run('transition_post_status', ['trash', 'publish', self::post($id, $type)]);
    }

    /** Delete the post for good. */
    public function delete(int $id, string $type): void
    {
        $this->run('before_delete_post', [$id, self::post($id, $type)]);
    }

    /** @return list<string> The announcements made, in order, without their arguments */
    public function names(): array
    {
        return array_column($this->announced, 0);
    }

    /**
     * @param list<mixed> $args
     * @param array{callable, int, int} ...$also Callbacks other plugins hook there
     */
    private function run(string $hook, array $args, array ...$also): void
    {
        $callbacks = [...$this->callbacks[$hook] ?? [], ...$also];

        // A stable sort, so equal priorities keep the order they were added in.
        usort($callbacks, static fn (array $a, array $b): int => $a[1] <=> $b[1]);

        foreach ($callbacks as [$callback, , $accepted]) {
            $callback(...array_slice($args, 0, $accepted));
        }
    }

    private static function post(int $id, string $type): \WP_Post
    {
        return new \WP_Post(['ID' => $id, 'post_type' => $type]);
    }
}
