<?php

declare(strict_types=1);

namespace TsmlForUnity\Tests\Support;

use function Brain\Monkey\Actions\expectAdded;
use function Brain\Monkey\Actions\expectDone;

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

    /** @var array<string, list<array{callable, int, int}>> */
    private array $callbacks = [];

    /** @var list<array<int, mixed>> Each announcement: its name, then its arguments. */
    public array $announced = [];

    /** An action one of whose listeners throws. */
    public string $failsOn = '';

    /** @param list<string> $announcements The actions to record */
    public function __construct(array $announcements)
    {
        foreach (['transition_post_status', 'acf/save_post', 'wp_trash_post', 'before_delete_post'] as $hook) {
            expectAdded($hook)->zeroOrMoreTimes()->whenHappen(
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
     * @param callable(): void $write Stores the submitted fields
     */
    public function submit(int $id, string $type, callable $write, string $from = 'publish', string $to = 'publish'): void
    {
        $this->run('transition_post_status', [$to, $from, self::post($id, $type)]);
        $this->run('acf/save_post', [$id], [$write, self::ACF_WRITES_AT, 0]);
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
