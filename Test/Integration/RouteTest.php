<?php declare(strict_types=1);

namespace Yireo\Webp2\Test\Integration;

use Magento\Framework\App\Route\ConfigInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * @magentoAppArea frontend
 */
class RouteTest extends TestCase
{
    public function testIfFrontendRouteIsMappedToModule()
    {
        $routeConfig = Bootstrap::getObjectManager()->get(ConfigInterface::class);
        $this->assertSame('webp', $routeConfig->getRouteByFrontName('webp'));
        $this->assertContains('Yireo_Webp2', $routeConfig->getModulesByFrontName('webp'));
    }
}
