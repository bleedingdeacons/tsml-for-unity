<?php

declare(strict_types=1);

namespace TsmlForUnity;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

use Psr\Container\ContainerInterface;
use ReflectionClass;
use TsmlForUnity\Auth\TsmlPasswordCredentialRepository;
use TsmlForUnity\Committees\TsmlCommitteeFactory;
use TsmlForUnity\Committees\TsmlCommitteeFields;
use TsmlForUnity\Committees\TsmlCommitteeRepository;
use TsmlForUnity\Contacts\TsmlContactFactory;
use TsmlForUnity\Groups\TsmlGroupChangeTracker;
use TsmlForUnity\Groups\TsmlGroupContactWriter;
use TsmlForUnity\Groups\TsmlGroupFactory;
use TsmlForUnity\Groups\TsmlGroupFields;
use TsmlForUnity\Groups\TsmlGroupFinder;
use TsmlForUnity\Groups\TsmlGroupRepository;
use TsmlForUnity\Groups\TsmlGroupViewFactory;
use TsmlForUnity\IntergroupMeetings\TsmlIntergroupMeetingChangeTracker;
use TsmlForUnity\IntergroupMeetings\TsmlIntergroupMeetingGroupAttendanceFactory;
use TsmlForUnity\IntergroupMeetings\TsmlIntergroupMeetingGroupAttendanceRepository;
use TsmlForUnity\IntergroupMeetings\TsmlIntergroupMeetingOfficerAttendanceFactory;
use TsmlForUnity\IntergroupMeetings\TsmlIntergroupMeetingOfficerAttendanceRepository;
use TsmlForUnity\IntergroupMeetings\TsmlIntergroupMeetingFactory;
use TsmlForUnity\IntergroupMeetings\TsmlIntergroupMeetingFields;
use TsmlForUnity\IntergroupMeetings\TsmlIntergroupMeetingFinder;
use TsmlForUnity\IntergroupMeetings\TsmlIntergroupMeetingRepository;
use TsmlForUnity\Locations\TsmlLocationFactory;
use TsmlForUnity\Locations\TsmlLocationRepository;
use TsmlForUnity\Meetings\TsmlMeetingFactory;
use TsmlForUnity\Meetings\TsmlMeetingFields;
use TsmlForUnity\Meetings\TsmlMeetingFinder;
use TsmlForUnity\Meetings\TsmlMeetingRepository;
use TsmlForUnity\Members\TsmlMemberFactory;
use TsmlForUnity\Members\TsmlMemberRevisor;
use TsmlForUnity\Members\TsmlMemberFields;
use TsmlForUnity\Members\TsmlMemberFinder;
use TsmlForUnity\Members\TsmlMemberRepository;
use TsmlForUnity\Members\TsmlMemberChangeTracker;
use TsmlForUnity\Members\TsmlMemberViewFactory;
use TsmlForUnity\Positions\TsmlPosition;
use TsmlForUnity\Positions\TsmlPositionFactory;
use TsmlForUnity\Positions\TsmlPositionFields;
use TsmlForUnity\Positions\TsmlPositionFinder;
use TsmlForUnity\Positions\TsmlPositionRepository;
use TsmlForUnity\Positions\TsmlPositionChangeTracker;
use TsmlForUnity\Positions\TsmlPositionViewFactory;
use TsmlForUnity\PrivacyPolicies\TsmlPrivacyPolicyFactory;
use TsmlForUnity\PrivacyPolicies\TsmlPrivacyPolicyFields;
use TsmlForUnity\PrivacyPolicies\TsmlPrivacyPolicyRepository;
use TsmlForUnity\Support\TsmlPostTypes;

use Unity\Auth\Interfaces\PasswordCredentialRepository;
use Unity\Committees\Interfaces\Committee;
use Unity\Committees\Interfaces\CommitteeFactory;
use Unity\Committees\Interfaces\CommitteeRepository;
use Unity\Contacts\Interfaces\ContactFactory;
use Unity\Core\Interfaces\Cache;
use Unity\Core\Interfaces\Configuration;
use Unity\Core\Interfaces\Container;
use Unity\Core\Interfaces\PostTypes;
use Unity\Core\PostTypeCacheInvalidator;
use Unity\Groups\Interfaces\Group;
use Unity\Groups\Interfaces\GroupChangeTracker;
use Unity\Groups\Interfaces\GroupContactWriter;
use Unity\Groups\Interfaces\GroupFactory;
use Unity\Groups\Interfaces\GroupFinder;
use Unity\Groups\Interfaces\GroupRepository;
use Unity\Groups\Interfaces\GroupViewFactory;
use Unity\IntergroupMeetings\Interfaces\GroupAttendanceFinder;
use Unity\IntergroupMeetings\Interfaces\IntergroupMeeting;
use Unity\IntergroupMeetings\Interfaces\IntergroupMeetingChangeTracker;
use Unity\IntergroupMeetings\Interfaces\IntergroupMeetingFactory;
use Unity\IntergroupMeetings\Interfaces\IntergroupMeetingFinder;
use Unity\IntergroupMeetings\Interfaces\IntergroupMeetingGroupAttendanceFactory;
use Unity\IntergroupMeetings\Interfaces\IntergroupMeetingGroupAttendanceRepository;
use Unity\IntergroupMeetings\Interfaces\IntergroupMeetingOfficerAttendanceFactory;
use Unity\IntergroupMeetings\Interfaces\IntergroupMeetingOfficerAttendanceRepository;
use Unity\IntergroupMeetings\Interfaces\IntergroupMeetingRepository;
use Unity\IntergroupMeetings\Interfaces\OfficerAttendanceFinder;
use Unity\Locations\Interfaces\LocationFactory;
use Unity\Locations\Interfaces\LocationRepository;
use Unity\Meetings\CachingMeetingRepository;
use Unity\Meetings\Interfaces\Meeting;
use Unity\Meetings\Interfaces\MeetingFactory;
use Unity\Meetings\Interfaces\MeetingFinder;
use Unity\Meetings\Interfaces\MeetingRepository;
use Unity\Members\CachingMemberRepository;
use Unity\Members\Interfaces\Member;
use Unity\Members\Interfaces\MemberChangeTracker;
use Unity\Members\Interfaces\MemberFactory;
use Unity\Members\Interfaces\MemberFinder;
use Unity\Members\MemberCacheInvalidator;
use Unity\Members\Interfaces\MemberRevisor;
use Unity\Members\Interfaces\MemberRepository;
use Unity\Members\Interfaces\MemberViewFactory;
use Unity\Positions\Interfaces\Position;
use Unity\Positions\Interfaces\PositionChangeTracker;
use Unity\Positions\Interfaces\PositionFactory;
use Unity\Positions\Interfaces\PositionFinder;
use Unity\Positions\Interfaces\PositionRepository;
use Unity\Positions\Interfaces\PositionViewFactory;
use Unity\PrivacyPolicies\Interfaces\PrivacyPolicy;
use Unity\PrivacyPolicies\Interfaces\PrivacyPolicyFactory;
use Unity\PrivacyPolicies\Interfaces\PrivacyPolicyRepository;

/**
 * Main Plugin Class
 *
 * Handles Unity availability checks and factory registration/retrieval.
 */
class Plugin
{
    use \Scribe\HasLogger;

    protected static function logChannel(): string
    {
        return 'tsml-for-unity';
    }

    /**
     * The oldest Unity this plugin works with.
     *
     * Everything below is registered against Unity's contracts without
     * looking for them first, so raise this whenever a release starts to
     * use something Unity has only just gained.
     */
    public const MINIMUM_UNITY_VERSION = '2.510.0';

    /** Whether a Unity this plugin can work with is running. */
    public static function unityIsAvailable(): bool
    {
        // Undefined when Unity is not active, or its kill switch is on.
        return self::supportsUnity(defined('UNITY_VERSION') ? (string) UNITY_VERSION : null);
    }

    /** @param string|null $version Null when there is no Unity */
    public static function supportsUnity(?string $version): bool
    {
        return $version !== null && version_compare($version, self::MINIMUM_UNITY_VERSION, '>=');
    }

    /**
     * @param class-string $class
     * @return array<string, mixed>
     * @throws \ReflectionException
     */
    private static function extractConstants($class): array
    {
        return (new ReflectionClass($class))->getConstants();
    }


    /**
     * A service that can be done without, or null when nothing provides it.
     *
     * Only for what a constructor accepts null for. Anything else is asked
     * for with get(), which names what is missing.
     *
     * @template T of object
     * @param class-string<T> $id
     * @return T|null
     */
    private static function resolveOptional(ContainerInterface $container, string $id): ?object
    {
        return $container->has($id) ? $container->get($id) : null;
    }

    /**
     * Hook every cache this plugin registered to WordPress's post and meta
     * actions.
     *
     * Called on unity/loaded rather than at registration time because each
     * one has to resolve its repository to find out whether caching is in
     * play at all, and resolving during unity/register_services would build
     * it before the container is finished.
     *
     * @param ContainerInterface $container Unity's PSR-11 dependency container
     * @return void
     */
    public static function registerCacheInvalidators(ContainerInterface $container): void
    {
        self::registerMemberCacheInvalidator($container);
        self::registerMeetingCacheInvalidator($container);
    }

    /**
     * Hook the member cache to WordPress's own post and meta actions.
     *
     * Only does anything when the registered repository turned out to be
     * Unity's caching decorator — with no object cache to wrap, there is
     * nothing to invalidate.
     *
     * @param ContainerInterface $container Unity's PSR-11 dependency container
     * @return void
     */
    public static function registerMemberCacheInvalidator(ContainerInterface $container): void
    {
        $repository = self::resolveOptional($container, MemberRepository::class);

        if (!$repository instanceof CachingMemberRepository) {
            return;
        }

        (new MemberCacheInvalidator($repository, TsmlMemberFields::POST_TYPE))->register();
    }

    /**
     * Hook the meeting cache to the same actions.
     *
     * Matters more than the member one: MeetingRepository is read-only, so
     * nothing else can ever invalidate a cached meeting. Without this hooked,
     * a meeting edited in the admin keeps serving its old day and time until
     * the entry expires.
     *
     * @param ContainerInterface $container Unity's PSR-11 dependency container
     * @return void
     */
    public static function registerMeetingCacheInvalidator(ContainerInterface $container): void
    {
        $repository = self::resolveOptional($container, MeetingRepository::class);

        if (!$repository instanceof CachingMeetingRepository) {
            return;
        }

        (new PostTypeCacheInvalidator($repository, TsmlMeetingFields::POST_TYPE))->register();
    }

    /**
     * Register the TSML factories with Unity's dependency container
     *
     * @param Container $container Unity's dependency container
     * @return void
     * @throws \ReflectionException
     */
    public static function registerWithUnity(Container $container): void
    {
        // Configuration
        $config = $container->get(Configuration::class);

        // The post type each model is stored as
        $container->register(PostTypes::class, static fn (): PostTypes => new TsmlPostTypes());

        // Register the member password store.
        //
        // Reach and Fellowship both sign in against it, and each used to
        // keep a private copy over a private table -- so a password set
        // in one was invisible to the other, and a reset in one left the
        // other stale with nothing to say so. A member has one password.
        $container->register(
            PasswordCredentialRepository::class,
            function (ContainerInterface $container) {
                global $wpdb;

                return new TsmlPasswordCredentialRepository($wpdb);
            }
        );

        // Register Contact Dependencies
        // Register Contact Factory
        $container->register(
            ContactFactory::class,
            function (ContainerInterface $container) {
                return new TsmlContactFactory();
            }
        );

        // Register Location Dependencies
        // Register Location Factory
        $container->register(
            LocationFactory::class,
            function (ContainerInterface $container) {
                return new TsmlLocationFactory();
            }
        );

        // Register Location Repository
        $container->register(
            LocationRepository::class,
            function (ContainerInterface $container) {
                return new TsmlLocationRepository($container->get(LocationFactory::class));
            }
        );

        // Register Meeting Dependencies
        // Register Meeting Factory
        $container->register(
            MeetingFactory::class,
            function (ContainerInterface $container) {
                return new TsmlMeetingFactory(
                    self::resolveOptional($container, ContactFactory::class),
                    self::resolveOptional($container, LocationRepository::class)
                );
            }
        );

        // Register Meeting Repository
        //
        // Wrapped in Unity's caching decorator when there is a cache to
        // wrap it with, exactly as the member repository below is. The
        // repository itself no longer caches: it held an hour-long cache
        // that nothing ever invalidated, so an edited meeting kept
        // serving its old day and time once an object cache made entries
        // outlive the request.
        $container->register(
            MeetingRepository::class,
            function (ContainerInterface $container) {
                $repository = new TsmlMeetingRepository($container->get(MeetingFactory::class));
                $cache = self::resolveOptional($container, Cache::class);

                return $cache === null ? $repository : new CachingMeetingRepository($repository, $cache);
            }
        );

        // Store the Position Fields
        $config->setConfig(Meeting::class, self::extractConstants(TsmlMeetingFields::class));

        // Register Group Dependencies
        // Register Group Factory
        $container->register(
            GroupFactory::class,
            function (ContainerInterface $container) {
                return new TsmlGroupFactory(
                    self::resolveOptional($container, ContactFactory::class),
                    self::resolveOptional($container, MeetingRepository::class)
                );
            }
        );

        // Register Group Repository
        $container->register(
            GroupRepository::class,
            function (ContainerInterface $container) {
                return new TsmlGroupRepository($container->get(GroupFactory::class));
            }
        );

        // Register GroupChangeTracker (overrides Unity's stub)
        $container->register(
            GroupChangeTracker::class,
            function (ContainerInterface $container) {
                return new TsmlGroupChangeTracker($container->get(GroupRepository::class));
            }
        );

        // Store the Group Fields
        $config->setConfig(Group::class, self::extractConstants(TsmlGroupFields::class));

        // Register Member Dependencies
        // Register member factory
        $container->register(
            MemberFactory::class,
            function (ContainerInterface $container) {
                return new TsmlMemberFactory();
            }
        );

        // Register Member Repository
        //
        // Wrapped in Unity's caching decorator when there is a cache to
        // wrap it with. Building a member is ~25 get_field() calls, and
        // the reads outnumber the writes heavily — Fellowship rebuilds
        // every member each time somebody opens Compose in the Link app.
        // Without a persistent object cache behind Cache the entries die
        // with the request and this costs a little bookkeeping; with one
        // it is the difference that route notices.
        $container->register(
            MemberRepository::class,
            function (ContainerInterface $container) {
                $repository = new TsmlMemberRepository($container->get(MemberFactory::class));
                $cache = self::resolveOptional($container, Cache::class);

                return $cache === null ? $repository : new CachingMemberRepository($repository, $cache);
            }
        );

        // Register MemberChangeTracker
        $container->register(
            MemberChangeTracker::class,
            function (ContainerInterface $container) {
                return new TsmlMemberChangeTracker($container->get(MemberRepository::class));
            }
        );

        // Register MemberRevisor — the safe way to build a modified copy
        // of an existing member. See the interface for why it exists
        // alongside MemberFactory rather than replacing it.
        $container->register(
            MemberRevisor::class,
            function (ContainerInterface $container) {
                return new TsmlMemberRevisor();
            }
        );

        // Store the Member Fields
        $config->setConfig(Member::class, self::extractConstants(TsmlMemberFields::class));

        // Register Position Dependencies
        // Register Position Factory
        $container->register(
            PositionFactory::class,
            function (ContainerInterface $container) {
                return new TsmlPositionFactory();
            }
        );

        // Register Position Repository
        $container->register(
            PositionRepository::class,
            function (ContainerInterface $container) {
                return new TsmlPositionRepository($container->get(PositionFactory::class));
            }
        );

        // Register Position Change Tracker
        $container->register(
            PositionChangeTracker::class,
            function (ContainerInterface $container) {
                return new TsmlPositionChangeTracker($container->get(PositionRepository::class));
            }
        );

        // Register Position View Factory
        $container->register(
            PositionViewFactory::class,
            function (ContainerInterface $container) {
                return new TsmlPositionViewFactory(
                    $container->get(PositionRepository::class),
                    $container->get(MemberRepository::class)
                );
            }
        );

        // Store the Position Fields
        $config->setConfig(Position::class, self::extractConstants(TsmlPositionFields::class));

        // Register Committee Dependencies
        // Register Committee Factory
        $container->register(
            CommitteeFactory::class,
            function (ContainerInterface $container) {
                return new TsmlCommitteeFactory();
            }
        );

        // Register Committee Repository
        //
        // Built with its own TsmlCommitteeFactory rather than resolving
        // CommitteeFactory::class from the container, unlike its siblings.
        // It needs the factory's createFromTerm(), which is absent from
        // Unity's interface because it takes a WP_Term -- so a container
        // binding could hand back something without the method, and the
        // failure would surface as a fatal on first use rather than at
        // registration.
        $container->register(
            CommitteeRepository::class,
            function (ContainerInterface $container) {
                return new TsmlCommitteeRepository(new TsmlCommitteeFactory());
            }
        );

        // Store the Committee Fields
        $config->setConfig(Committee::class, self::extractConstants(TsmlCommitteeFields::class));

        // Register Privacy Policy Dependencies
        // Register Privacy Policy Factory
        $container->register(
            PrivacyPolicyFactory::class,
            function (ContainerInterface $container) {
                return new TsmlPrivacyPolicyFactory();
            }
        );

        // Register Privacy Policy Repository
        $container->register(
            PrivacyPolicyRepository::class,
            function (ContainerInterface $container) {
                return new TsmlPrivacyPolicyRepository($container->get(PrivacyPolicyFactory::class));
            }
        );

        // Store the Privacy Policy Fields
        $config->setConfig(PrivacyPolicy::class, self::extractConstants(TsmlPrivacyPolicyFields::class));

        // Register intergroup meeting factory and repository
        // Register Intergroup Meeting Factory
        $container->register(
            IntergroupMeetingFactory::class,
            function (ContainerInterface $container) {
                return new TsmlIntergroupMeetingFactory();
            }
        );

        // Register intergroup meeting repository
        $container->register(
            IntergroupMeetingRepository::class,
            function (ContainerInterface $container) {
                return new TsmlIntergroupMeetingRepository($container->get(IntergroupMeetingFactory::class));
            }
        );

        // Store the Group Fields
        $config->setConfig(IntergroupMeeting::class, self::extractConstants(TsmlIntergroupMeetingFields::class));

        // Register Intergroup Meeting Change Tracker
        $container->register(
            IntergroupMeetingChangeTracker::class,
            function (ContainerInterface $container) {
                return new TsmlIntergroupMeetingChangeTracker($container->get(IntergroupMeetingRepository::class));
            }
        );

        // Register Intergroup Meeting Attendance Dependencies
        // Register Intergroup Meeting Attendance Factory
        $container->register(
            IntergroupMeetingGroupAttendanceFactory::class,
            function (ContainerInterface $container) {
                return new TsmlIntergroupMeetingGroupAttendanceFactory();
            }
        );

        // Register Intergroup Meeting Attendance Repository
        $container->register(
            IntergroupMeetingGroupAttendanceRepository::class,
            function (ContainerInterface $container) {
                return new TsmlIntergroupMeetingGroupAttendanceRepository(
                    $container->get(IntergroupMeetingGroupAttendanceFactory::class)
                );
            }
        );

        // Register Intergroup Meeting Officer Attendance Dependencies
        // Register Intergroup Meeting Officer Attendance Factory
        $container->register(
            IntergroupMeetingOfficerAttendanceFactory::class,
            function (ContainerInterface $container) {
                return new TsmlIntergroupMeetingOfficerAttendanceFactory();
            }
        );

        // Register Intergroup Meeting Officer Attendance Repository
        $container->register(
            IntergroupMeetingOfficerAttendanceRepository::class,
            function (ContainerInterface $container) {
                return new TsmlIntergroupMeetingOfficerAttendanceRepository(
                    $container->get(IntergroupMeetingOfficerAttendanceFactory::class)
                );
            }
        );

        self::registerFinders($container);

        // Register GroupViewFactory
        $container->register(
            GroupViewFactory::class,
            function (ContainerInterface $container) {
                return new TsmlGroupViewFactory(
                    $container->get(GroupRepository::class),
                    $container->get(MemberRepository::class)
                );
            }
        );

        // Register MemberViewFactory
        $container->register(
            MemberViewFactory::class,
            function (ContainerInterface $container) {
                return new TsmlMemberViewFactory(
                    $container->get(MemberRepository::class),
                    $container->get(GroupRepository::class),
                    $container->get(PositionRepository::class)
                );
            }
        );

        self::logDebug('Initialised', ['version' => defined('TSML_FOR_UNITY_VERSION') ? TSML_FOR_UNITY_VERSION : 'unknown']);
    }

    /**
     * Register what searches and pages, as opposed to looking one record up.
     *
     * Each finder has a repository of its own rather than the registered one,
     * which for members and meetings is Unity's cache. That holds whole lists
     * and single records, so it has nothing to offer a search or a page.
     */
    private static function registerFinders(Container $container): void
    {
        $container->register(MemberFinder::class, static fn (ContainerInterface $c): MemberFinder => new TsmlMemberFinder(
            new TsmlMemberRepository($c->get(MemberFactory::class))
        ));

        $container->register(GroupFinder::class, static fn (ContainerInterface $c): GroupFinder => new TsmlGroupFinder(
            new TsmlGroupRepository($c->get(GroupFactory::class))
        ));

        $container->register(PositionFinder::class, static fn (ContainerInterface $c): PositionFinder => new TsmlPositionFinder(
            new TsmlPositionRepository($c->get(PositionFactory::class))
        ));

        $container->register(MeetingFinder::class, static fn (ContainerInterface $c): MeetingFinder => new TsmlMeetingFinder(
            new TsmlMeetingRepository($c->get(MeetingFactory::class))
        ));

        $container->register(IntergroupMeetingFinder::class, static fn (ContainerInterface $c): IntergroupMeetingFinder => new TsmlIntergroupMeetingFinder(
            new TsmlIntergroupMeetingRepository($c->get(IntergroupMeetingFactory::class))
        ));

        $container->register(GroupContactWriter::class, static fn (): GroupContactWriter => new TsmlGroupContactWriter());

        // The registers answer for themselves.
        $container->register(
            GroupAttendanceFinder::class,
            static fn (ContainerInterface $c): GroupAttendanceFinder =>
                new TsmlIntergroupMeetingGroupAttendanceRepository(
                    $c->get(IntergroupMeetingGroupAttendanceFactory::class)
                )
        );

        $container->register(
            OfficerAttendanceFinder::class,
            static fn (ContainerInterface $c): OfficerAttendanceFinder =>
                new TsmlIntergroupMeetingOfficerAttendanceRepository(
                    $c->get(IntergroupMeetingOfficerAttendanceFactory::class)
                )
        );
    }
}
