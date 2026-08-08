<?php

namespace {
    require_once __DIR__.'/DeployerTaskStubs.php';
    require_once __DIR__.'/../../src/tasks/deploy/deploy_url.php';

    it('builds a machine-parseable marker line with the deployed URL', function () {
        expect(\Deployer\deployUrlMarker('taskadabra.perspikapps.fr'))
            ->toBe('##KLICK_DEPLOY_URL##https://taskadabra.perspikapps.fr');
    });
}
