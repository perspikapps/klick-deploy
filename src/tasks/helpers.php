<?php

namespace Deployer;

use RuntimeException;

/**
 * Returns true when the current host is labelled as an unstable environment.
 */
function isUnstable(): bool
{
    return (currentHost()->getLabels()['env'] ?? 'production') === 'unstable';
}

/**
 * Derives a short, deterministic, filesystem/DNS/MySQL-safe slug identifying a
 * per-branch preview deployment.
 *
 * Different branch names are very unlikely to collide (a 6-hex-digit hash of
 * the full branch name is always appended, alongside the truncated label),
 * though — being a short hash — collision-resistant rather than collision-free.
 * The result is bounded in length regardless of how long the branch name is,
 * so it stays safe to use in subdomain labels (DNS 63 char limit) and cPanel
 * database/user names (64 char limit) once combined with the rest of the
 * naming scheme.
 *
 * @throws RuntimeException If the branch name contains no alphanumeric
 *                          characters, or $maxLabelLength is less than 1.
 */
function branchScopeSlug(string $branch, int $maxLabelLength = 10): string
{
    if ($maxLabelLength < 1) {
        throw new RuntimeException("maxLabelLength must be at least 1, got [{$maxLabelLength}].");
    }

    $normalized = strtolower(trim($branch));
    $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', $normalized), '-');

    if ($slug === '') {
        throw new RuntimeException("Cannot derive a preview scope from branch name [{$branch}]: it contains no alphanumeric characters.");
    }

    $hash = substr(md5($normalized), 0, 6);
    $label = trim(substr($slug, 0, $maxLabelLength), '-');

    return $label.'-'.$hash;
}

/**
 * Resolves the database/user name for the current host.
 *
 * When a per-branch preview scope is active,
 * the name is suffixed with the scope slug so concurrent preview deployments
 * against the same host template never share a database.
 *
 * @throws RuntimeException If required host configuration is missing, or the
 *                          resulting name exceeds cPanel's 64 character limit.
 */
function databaseScopeSlug(int $maxLabelLength = 64): string
{
    // Retrieve the remote user
    $user = currentHost()->get('remote_user');
    if (empty($user)) {
        throw new RuntimeException('No remote user found.');
    }

    // Retrieve the application name
    $name = currentHost()->getLabels()['name'] ?? '';
    if (empty($name)) {
        throw new RuntimeException('No application name found.');
    }

    // Retrieve the environment or use a default value
    $env = currentHost()->getLabels()['env'] ?? 'default';
    if (empty($env)) {
        throw new RuntimeException('No environment found.');
    }

    // Build the database name
    $db_name = $user.'_'.strtolower($name).'_'.strtolower($env);

    // Suffix with the per-branch preview scope, if any
    $scope = get('branch_scope', null);
    if (! empty($scope)) {
        $db_name .= '_'.$scope;
    }

    // cPanel/MySQL hard-limits database and user names to 64 characters; fail
    // clearly here instead of letting the UAPI call fail with a cryptic error.
    if (strlen($db_name) > $maxLabelLength) {
        throw new RuntimeException("Generated database name [{$db_name}] exceeds the maximum length of {$maxLabelLength} characters. Shorten the application name, environment label, or branch name.");
    }

    return $db_name;
}
