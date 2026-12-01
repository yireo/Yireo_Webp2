<?php declare(strict_types=1);

namespace Yireo\Webp2\Test\Integration\Adminhtml;

use Magento\Framework\Acl\Builder as AclBuilder;
use Magento\TestFramework\TestCase\AbstractBackendController;

/**
 * @magentoAppArea adminhtml
 */
class ConfigSectionTest extends AbstractBackendController
{
    protected $resource = 'Yireo_Webp2::config';

    protected $expectedNoAccessResponseCode = 302;

    protected $uri = 'backend/admin/system_config/edit/section/yireo_webp2';

    public function testIfConfigSectionContainsAllFields()
    {
        $this->dispatch($this->uri);
        $this->assertSame(200, $this->getResponse()->getHttpResponseCode());
        $body = (string)$this->getResponse()->getBody();

        foreach (['enabled', 'quality_level', 'auto_limit', 'convertors', 'encoding'] as $field) {
            $this->assertStringContainsString('id="yireo_webp2_settings_' . $field . '"', $body);
        }

        foreach (['cwebp', 'gd', 'imagick', 'lossy', 'lossless', 'auto'] as $optionValue) {
            $this->assertMatchesRegularExpression('/<option[^>]+value="' . $optionValue . '"/', $body);
        }

        $this->assertStringContainsString('Consider sponsoring this extension', $body);
    }

    public function testIfAclResourceExists()
    {
        $acl = $this->_objectManager->get(AclBuilder::class)->getAcl();
        $this->assertTrue($acl->hasResource('Yireo_Webp2::config'));
    }
}
