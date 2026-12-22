<?php

namespace App\Integrations\Contracts;

use App\Integrations\Support\ConnectionContext;
use App\Integrations\Support\TestResult;

/** Extra buttons on the provider card, e.g. "send test SMS". */
interface HasActions
{
    /** @return array<string, array{0:string,1:string}> action key => [Arabic label, English label] */
    public function actions(): array;

    public function runAction(ConnectionContext $context, string $action, array $input = []): TestResult;
}
