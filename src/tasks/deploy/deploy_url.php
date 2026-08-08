<?php

namespace Deployer;

/**
 * Builds the machine-parseable marker line carrying the final deployed URL.
 * actions/run-deployer greps this out of the command's output and exposes
 * it as the `deploy-url` step/action output, so CI can (e.g.) comment the
 * URL on the triggering pull request.
 */
function deployUrlMarker(string $alias): string
{
    return '##KLICK_DEPLOY_URL##https://'.$alias;
}

/**
 * Prints the deployed URL marker after a successful deploy.
 *
 * Runs after cpanel:branch_scope (or any other alias override) has already
 * applied, so {{alias}} always reflects the real deployed host.
 */
task('deploy:report_url', function () {
    writeln(deployUrlMarker(get('alias')));
})->hidden();

after('deploy:symlink', 'deploy:report_url');
