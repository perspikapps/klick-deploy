<?php

namespace Deployer;

use RuntimeException;
use Symfony\Component\Console\Input\InputOption;

option(
    'branch-scope',
    null,
    InputOption::VALUE_OPTIONAL,
    "Branch name identifying an isolated per-branch preview deployment. When set, the host's alias, deploy_path, and database name are all suffixed with a short, deterministic slug derived from this value, so concurrent branches deployed against the same host template never collide. Leave empty for a normal (non-preview) deployment."
);

/**
 * Rewrites alias/deploy_path for an isolated per-branch preview deployment.
 *
 * The host's alias must be configured as a subdomain (e.g. `app-alpha.example.com`)
 * so a sibling subdomain label can be derived for the preview (e.g.
 * `app-alpha-feature-fo-1a2b3c.example.com`). This keeps the result a single,
 * flat DNS label instead of a nested subdomain, which cPanel's SubDomain API
 * does not reliably support.
 *
 * @return string|null The derived scope slug, or null when $branchScope is
 *                      empty (i.e. this is a normal, non-preview deployment
 *                      and the host is used exactly as configured).
 */
function applyBranchScopeOverrides(?string $branchScope): ?string
{
    $branchScope = trim((string) $branchScope);

    if ($branchScope === '') {
        return null;
    }

    $scope = branchScopeSlug($branchScope);

    $alias = get('alias');
    $rootDomain = getRootDomain($alias);
    $subDomain = getSubDomain($alias);

    if (empty($subDomain)) {
        throw new RuntimeException("Cannot derive a per-branch preview alias for [{$alias}]: it is not configured as a subdomain (e.g. app-alpha.example.com).");
    }

    $scopedAlias = $subDomain.'-'.$scope.'.'.$rootDomain;
    $scopedPath = rtrim((string) get('deploy_path'), '/').'-'.$scope;

    info('Preview scope <fg=bright-magenta>'.$branchScope.'</> → alias <fg=bright-cyan>'.$scopedAlias.'</>, path <fg=bright-cyan>'.$scopedPath.'</>');

    set('alias', $scopedAlias);
    set('deploy_path', $scopedPath);
    set('branch_scope', $scope);

    return $scope;
}

desc('Derive an isolated alias/deploy_path/database name for a per-branch preview deployment');
task('cpanel:branch_scope', function () {
    applyBranchScopeOverrides(input()->getOption('branch-scope'));
})->select('type=cpanel');

// Must run before deploy:info, the very first task in the `deploy` chain, so
// every later task — provisioning, env vars, crontab — sees the scoped
// alias/deploy_path rather than the host's literal configuration.
before('deploy:info', 'cpanel:branch_scope');
