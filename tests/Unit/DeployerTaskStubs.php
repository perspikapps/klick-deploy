<?php

/**
 * Shared stand-ins for the subset of Deployer's global functions the
 * klick-deploy task files call at require-time (desc/task/before/after/set)
 * or from within a task closure (currentHost/warning/invoke), so those
 * files' non-Deployer-runtime logic can be exercised without a real `dep`
 * run.
 *
 * Every klick-deploy task test should require this file instead of
 * declaring its own copies: declaring the same function name in more than
 * one test file is a "Cannot redeclare function" fatal error waiting to
 * happen the moment both files load in the same PHPUnit/Pest process.
 *
 * Deliberately does not stub isUnstable(): that one is real klick-deploy
 * code (src/tasks/helpers.php), not a Deployer core function, so it must
 * stay the genuine implementation everywhere. Tests that need to control
 * its result should stub currentHost() instead (see
 * KlickDeployAutoUnlockTest).
 */
namespace Deployer {
    if (! class_exists(__NAMESPACE__.'\\TaskStub')) {
        class TaskStub
        {
            public function __call(string $name, array $arguments): self
            {
                return $this;
            }
        }
    }

    if (! function_exists(__NAMESPACE__.'\\desc')) {
        function desc(string $description): void {}
    }

    if (! function_exists(__NAMESPACE__.'\\set')) {
        function set(string $name, $value): void {}
    }

    if (! function_exists(__NAMESPACE__.'\\task')) {
        function task(string $name, callable $callback): TaskStub
        {
            $GLOBALS['__deployer_test_tasks'][$name] = $callback;

            return new TaskStub;
        }
    }

    if (! function_exists(__NAMESPACE__.'\\before')) {
        function before(string $task, string $do): void {}
    }

    if (! function_exists(__NAMESPACE__.'\\after')) {
        function after(string $task, string $do): void {}
    }

    if (! function_exists(__NAMESPACE__.'\\currentHost')) {
        function currentHost(): object
        {
            return new class
            {
                public function getLabels(): array
                {
                    return $GLOBALS['__deployer_test_host_labels'] ?? [];
                }
            };
        }
    }

    if (! function_exists(__NAMESPACE__.'\\warning')) {
        function warning(string $message): void
        {
            $GLOBALS['__deployer_test_warnings'][] = $message;
        }
    }

    if (! function_exists(__NAMESPACE__.'\\invoke')) {
        function invoke(string $task): void
        {
            $GLOBALS['__deployer_test_invoked'][] = $task;
        }
    }
}
