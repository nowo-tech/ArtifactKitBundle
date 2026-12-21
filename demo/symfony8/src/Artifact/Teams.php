<?php

declare(strict_types=1);

namespace App\Artifact;

/**
 * The demo's two teams (the kit's scopes) and who does what in them. Fixed in code: the demo shows the kit, not a
 * membership screen. Route value = scope key (`team-a`, `team-b`).
 */
final class Teams
{
    /** Scope key => title. */
    public const TEAMS = [
        'team-a' => 'Team A',
        'team-b' => 'Team B',
    ];

    /** Scope key => person => role (viewer: view; editor: also publish, restore, rename, trash own; manager: all). */
    public const ROLES = [
        'team-a' => ['alice' => 'manager', 'bob' => 'editor', 'carol' => 'viewer'],
        'team-b' => ['dave' => 'manager', 'bob' => 'viewer'],
    ];

    /** Instance administrators: block and unblock any artifact, without opening it (contract 3.4). */
    public const INSTANCE_ADMINS = ['root'];

    /** Display names (the kit shows them in the fixed warning, inside `<bdi>`). */
    public const NAMES = [
        'alice' => 'Alice (manager, Team A)',
        'bob'   => 'Bob (editor, Team A)',
        'carol' => 'Carol (viewer, Team A)',
        'dave'  => 'Dave (manager, Team B)',
        'root'  => 'Root (administrator)',
    ];

    /**
     * The role of a person in a team, or null.
     */
    public static function role(string $scopeKey, string $person): ?string
    {
        return self::ROLES[$scopeKey][$person] ?? null;
    }
}
