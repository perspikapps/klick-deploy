<?php

namespace Deployer;

use RuntimeException;

/**
 * Removes a per-branch preview deployment: subdomain, database, database
 * user, mail account, and the deploy_path directory tree.
 *
 * Requires --branch-scope so it can never be pointed at a non-preview host —
 * without a scope there is nothing to derive, and the task refuses to run.
 */
desc('Remove a per-branch cPanel preview deployment (subdomain, database, mail, files)');
task('cpanel:teardown', function () {

    $branchScope = trim((string) input()->getOption('branch-scope'));

    if ($branchScope === '') {
        throw new RuntimeException('cpanel:teardown requires --branch-scope=<branch-name>. Refusing to operate on a non-preview host.');
    }

    $scope = applyBranchScopeOverrides($branchScope);

    $alias = get('alias');
    $deployPath = rtrim((string) get('deploy_path'), '/');

    // Defensive guard before any destructive action: the scoped deploy_path
    // must actually be derived from this scope, never the host's base path.
    if (! str_ends_with($deployPath, '-'.$scope)) {
        throw new RuntimeException("Refusing to remove [{$deployPath}]: it does not look like a scoped preview path.");
    }

    info('Tearing down preview deployment for branch <fg=bright-magenta>'.$branchScope.'</> ('.$alias.')');

    // Remove the subdomain via cPanel API 2 (not UAPI - SubDomain::delsubdomain
    // is unreliable through UAPI on some cPanel builds). Tolerant: it may
    // already be gone, or the preview may never have been deployed - teardown
    // must stay idempotent.
    info('Removing subdomain <fg=bright-magenta>'.$alias.'</>');
    api2('SubDomain', 'delsubdomain', ['domain' => $alias], tolerant: true);

    // Remove the database and its user (mysql-labelled hosts only)
    if ((currentHost()->getLabels()['db'] ?? null) === 'mysql') {
        $db_name = databaseScopeSlug();

        info('Removing database <fg=bright-magenta>'.$db_name.'</>');
        uapi('Mysql', 'delete_database', ['name' => $db_name], tolerant: true);

        info('Removing database user <fg=bright-magenta>'.$db_name.'</>');
        uapi('Mysql', 'delete_user', ['name' => $db_name], tolerant: true);
    }

    // Remove the mailer account (smtp-labelled hosts only)
    if ((currentHost()->getLabels()['mail'] ?? null) === 'smtp') {
        $mailerEmail = 'no-reply@'.$alias;

        info('Removing mail account <fg=bright-magenta>'.$mailerEmail.'</>');
        uapi('Email', 'delete_pop', ['email' => 'no-reply', 'domain' => $alias], tolerant: true);
    }

    // Remove the deployment files
    info('Removing deploy path <fg=bright-magenta>'.$deployPath.'</>');
    run('rm -rf '.escapeshellarg($deployPath));

    info('Preview deployment for branch <fg=bright-magenta>'.$branchScope.'</> torn down.');
})->select('type=cpanel');
