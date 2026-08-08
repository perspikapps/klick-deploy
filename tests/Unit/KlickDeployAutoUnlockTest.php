<?php

namespace {
    require_once __DIR__.'/DeployerTaskStubs.php';
    require_once __DIR__.'/../../src/tasks/helpers.php'; // Real isUnstable(), driven by the stubbed currentHost().
    require_once __DIR__.'/../../src/tasks/deploy/deploy_auto_unlock.php';

    beforeEach(function () {
        $GLOBALS['__deployer_test_host_labels'] = [];
        $GLOBALS['__deployer_test_warnings'] = [];
        $GLOBALS['__deployer_test_invoked'] = [];
    });

    it('force-unlocks after a failed deploy on unstable environments', function () {
        $GLOBALS['__deployer_test_host_labels'] = ['env' => 'unstable'];

        ($GLOBALS['__deployer_test_tasks']['deploy:auto_unlock'])();

        expect($GLOBALS['__deployer_test_invoked'])->toBe(['deploy:unlock']);
        expect($GLOBALS['__deployer_test_warnings'])->toHaveCount(1);
    });

    it('does nothing on stable environments', function () {
        $GLOBALS['__deployer_test_host_labels'] = ['env' => 'production'];

        ($GLOBALS['__deployer_test_tasks']['deploy:auto_unlock'])();

        expect($GLOBALS['__deployer_test_invoked'])->toBe([]);
        expect($GLOBALS['__deployer_test_warnings'])->toBe([]);
    });
}
