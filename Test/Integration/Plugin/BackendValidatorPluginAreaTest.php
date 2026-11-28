<?php

declare(strict_types=1);

namespace Yireo\AdminCheckMaxInputVars\Test\Integration\Plugin;

use Magento\Backend\App\Request\BackendValidator;
use Magento\Framework\Interception\DefinitionInterface;
use Magento\Framework\Interception\PluginListInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * @magentoAppArea frontend
 */
class BackendValidatorPluginAreaTest extends TestCase
{
    public function testPluginIsNotRegisteredInFrontendArea(): void
    {
        $pluginList = Bootstrap::getObjectManager()->get(PluginListInterface::class);
        $next = $pluginList->getNext(BackendValidator::class, 'validate');
        $this->assertNotContains(
            'Yireo_AdminCheckMaxInputVars::validateInputLimits',
            (array)($next[DefinitionInterface::LISTENER_AFTER] ?? [])
        );
    }
}
