<?php

declare(strict_types=1);

namespace KeruStudio\WhatsAppCloudApi\Laravel\Tests\Fixtures\Flows;

final class BrokenFlow
{
    /**
     * @return array<string, string>
     */
    public function init(): array
    {
        return ['screen' => 'BOOKING'];
    }
}
