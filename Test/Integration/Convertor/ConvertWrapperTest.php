<?php declare(strict_types=1);

namespace Yireo\Webp2\Test\Integration\Convertor;

use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Yireo\Webp2\Config\Config;
use Yireo\Webp2\Convertor\ConvertWrapper;

class ConvertWrapperTest extends TestCase
{
    public function testIfDefaultOptionsArePassedToWebPConvert()
    {
        $convertWrapper = Bootstrap::getObjectManager()->create(ConvertWrapper::class);

        $this->assertSame([
            'quality' => 80,
            'auto-limit' => true,
            'encoding' => 'lossy',
        ], $convertWrapper->getOptions());
    }

    /**
     * @magentoConfigFixture current_store yireo_webp2/settings/quality_level 65
     * @magentoConfigFixture current_store yireo_webp2/settings/encoding auto
     */
    public function testIfStoreOptionsArePassedToWebPConvert()
    {
        $convertWrapper = Bootstrap::getObjectManager()->create(ConvertWrapper::class);

        $this->assertSame([
            'quality' => 65,
            'auto-limit' => true,
            'encoding' => 'auto',
        ], $convertWrapper->getOptions());
    }

    /**
     * @magentoConfigFixture current_store yireo_webp2/settings/quality_level 65
     * @magentoConfigFixture current_store yireo_webp2/settings/auto_limit 0
     */
    public function testIfAutoLimitCanBeDisabled()
    {
        $convertWrapper = Bootstrap::getObjectManager()->create(ConvertWrapper::class);

        $this->assertSame([
            'quality' => 65,
            'auto-limit' => false,
            'encoding' => 'lossy',
        ], $convertWrapper->getOptions());
    }

    /**
     * @magentoConfigFixture current_store yireo_webp2/settings/convertors gd,wpc,ewww
     */
    public function testIfRemovedConvertorsAreSkippedFromStoredConfig()
    {
        $config = Bootstrap::getObjectManager()->create(Config::class);
        $this->assertSame(['gd'], $config->getConvertors());
    }
}
