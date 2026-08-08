<?php

namespace Deployer;

use RuntimeException;

/**
 * Computes a deterministic hash identifying an ordered sequence of task
 * names, such as the resolved pipeline returned by Deployer's
 * ScriptManager::getTasks() for a given command.
 */
function hashExecutionPlan(array $taskNames): string
{
    return hash('sha256', implode('|', $taskNames));
}

/**
 * Verifies the resolved 'deploy' execution plan against an optional
 * `deploy_plan_hash` declared in deploy.yml, before the deploy lock is
 * acquired.
 *
 * The plan is the exact ordered list of tasks Deployer's ScriptManager
 * would run for the 'deploy' command (including before/after hooks), so a
 * mismatch means the task pipeline itself has drifted from what deploy.yml
 * was reviewed against - e.g. a recipe/dependency update silently adding or
 * reordering tasks. When the hashes differ, the plan about to run, its
 * computed hash, and the configured hash are logged and the deploy aborts.
 *
 * `deploy_plan_hash` may be set globally under deploy.yml's top-level
 * `config:` block, or overridden per host. Leaving it unset means no
 * verification is performed: the check only logs the computed hash for
 * visibility and never blocks the deploy.
 */
task('deploy:plan_verify', function () {
    $taskNames = array_map(
        fn (Task\Task $task) => $task->getName(),
        Deployer::get()->scriptManager->getTasks('deploy')
    );

    $planHash = hashExecutionPlan($taskNames);
    $expectedHash = trim((string) get('deploy_plan_hash', ''));

    if ($expectedHash === '') {
        info("Execution plan hash: <fg=cyan>{$planHash}</> (no deploy_plan_hash configured in deploy.yml - skipping verification).");

        return;
    }

    if (! hash_equals($expectedHash, $planHash)) {
        warning('Execution plan about to start: '.implode(' -> ', $taskNames));

        throw new RuntimeException(
            "Deploy plan hash mismatch: computed [{$planHash}] does not match the deploy_plan_hash [{$expectedHash}] configured in deploy.yml.\n".
            'The deploy task pipeline has changed since this hash was recorded. Review the change and update deploy_plan_hash if intentional.'
        );
    }

    info("Execution plan hash verified: <fg=green>{$planHash}</>.");
})->hidden();

before('deploy:lock', 'deploy:plan_verify');
