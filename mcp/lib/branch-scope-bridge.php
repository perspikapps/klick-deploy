<?php

/**
 * Standalone bridge invoked by the MCP server (see branchScope.mjs) to
 * compute exactly the alias/deploy_path/database-suffix a per-branch preview
 * deployment would use — by loading the *real* klick-deploy Deployer recipe
 * functions (branchScopeSlug, getRootDomain, getSubDomain) instead of
 * reimplementing the same string logic a second time in JavaScript.
 *
 * Deployer's own global functions (task, desc, option, before, after) are
 * stubbed as no-ops so the recipe files can be `require`d outside of an
 * actual `dep` run, with no SSH/host context required.
 *
 * Usage: php branch-scope-bridge.php <alias> <deploy_path> <branch-name>
 * Output: a single JSON object on stdout, or a message on stderr + exit 1.
 */

namespace Symfony\Component\Console\Input {
    class InputOption
    {
        const VALUE_NONE = 1;

        const VALUE_REQUIRED = 2;

        const VALUE_OPTIONAL = 4;

        const VALUE_IS_ARRAY = 8;
    }
}

namespace Deployer {
    class TaskStub
    {
        public function __call($name, $arguments)
        {
            return $this;
        }
    }

    function desc(string $description): void {}

    function task(string $name, callable $callback): TaskStub
    {
        return new TaskStub;
    }

    function before(string $task, $do): void {}

    function after(string $task, $do): void {}

    function option(...$arguments): void {}
}

namespace {
    [, $alias, $deployPath, $branch] = $argv + [null, null, null, null];

    if (empty($alias) || empty($deployPath) || empty($branch)) {
        fwrite(STDERR, "Usage: php branch-scope-bridge.php <alias> <deploy_path> <branch-name>\n");
        exit(1);
    }

    require __DIR__.'/../../src/tasks/helpers.php';
    require __DIR__.'/../../src/tasks/cpanel.php';

    try {
        $scope = \Deployer\branchScopeSlug($branch);
        $rootDomain = \Deployer\getRootDomain($alias);
        $subDomain = \Deployer\getSubDomain($alias);

        if ($subDomain === '') {
            throw new \RuntimeException("Alias [{$alias}] is not configured as a subdomain (e.g. app-alpha.example.com); per-branch preview scoping cannot derive a sibling subdomain from it.");
        }

        echo json_encode([
            'scope' => $scope,
            'alias' => $subDomain.'-'.$scope.'.'.$rootDomain,
            'deployPath' => rtrim($deployPath, '/').'-'.$scope,
        ]);
    } catch (\Throwable $e) {
        fwrite(STDERR, $e->getMessage()."\n");
        exit(1);
    }
}
