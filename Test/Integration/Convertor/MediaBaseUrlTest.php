<?php declare(strict_types=1);

namespace Yireo\Webp2\Test\Integration\Convertor;

use Magento\Config\Model\ResourceModel\Config as ConfigResource;
use Magento\Framework\App\Config\MutableScopeConfigInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Store\Model\App\Emulation;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Yireo\NextGenImages\Image\ImageFactory;
use Yireo\NextGenImages\Util\HtmlReplacer;
use Yireo\Webp2\Convertor\Convertor;
use Yireo\Webp2\Test\Integration\Common;

class MediaBaseUrlTest extends Common
{
    private const MEDIA_URL = 'https://cdn.example.com/media/';

    private const IMAGE_PATH = 'catalog/product/cache/yireo_webp2_test/flowers.jpg';

    private const MEDIA_URL_PATHS = [
        'web/unsecure/base_media_url',
        'web/secure/base_media_url',
    ];

    private const CONFIG = [
        'yireo_nextgenimages/settings/enabled' => '1',
        'yireo_nextgenimages/settings/convert_images' => '1',
        'yireo_nextgenimages/settings/target_directory' => 'same_as_source',
        'yireo_nextgenimages/settings/hash' => '0',
        'yireo_webp2/settings/enabled' => '1',
    ];

    private string $folder = '';

    protected function setUp(): void
    {
        parent::setUp();

        $configResource = $this->_objectManager->get(ConfigResource::class);
        foreach (self::MEDIA_URL_PATHS as $path) {
            $configResource->saveConfig($path, self::MEDIA_URL);
        }

        $this->resetStores();

        $scopeConfig = $this->_objectManager->get(MutableScopeConfigInterface::class);
        foreach (self::CONFIG as $path => $value) {
            $scopeConfig->setValue($path, $value, 'store', 'default');
        }

        $mediaFolder = $this->_objectManager->get(DirectoryList::class)->getPath(DirectoryList::MEDIA);
        $this->folder = $mediaFolder . '/' . dirname(self::IMAGE_PATH);
        if (!is_dir($this->folder)) {
            mkdir($this->folder, 0777, true);
        }

        $modulePath = $this->_objectManager->get(ComponentRegistrar::class)
            ->getPath(ComponentRegistrar::MODULE, 'Yireo_Webp2');
        copy($modulePath . '/view/frontend/web/images/test/flowers.jpg', $this->folder . '/flowers.jpg');
    }

    protected function tearDown(): void
    {
        foreach (glob($this->folder . '/*') ?: [] as $file) {
            unlink($file);
        }

        if (is_dir($this->folder)) {
            rmdir($this->folder);
        }

        $configResource = $this->_objectManager->get(ConfigResource::class);
        foreach (self::MEDIA_URL_PATHS as $path) {
            $configResource->deleteConfig($path);
        }

        $this->resetStores();
        $this->_objectManager->get(MutableScopeConfigInterface::class)->clean();
        parent::tearDown();
    }

    public function testIfWebpUrlUsesMediaBaseUrl(): void
    {
        $image = $this->_objectManager->get(ImageFactory::class)
            ->createFromUrl(self::MEDIA_URL . self::IMAGE_PATH);
        $webpImage = $this->_objectManager->get(Convertor::class)->convertImage($image);

        $this->assertSame($this->folder . '/flowers.jpg.webp', $webpImage->getPath());
        $this->assertSame(self::MEDIA_URL . self::IMAGE_PATH . '.webp', $webpImage->getUrl());
    }

    public function testIfPictureSourceUsesMediaBaseUrl(): void
    {
        $html = '<div><img src="' . self::MEDIA_URL . self::IMAGE_PATH . '" alt="flowers"/></div>';
        $emulation = $this->_objectManager->get(Emulation::class);
        $storeId = (int)$this->_objectManager->get(StoreManagerInterface::class)->getStore()->getId();
        $emulation->startEnvironmentEmulation($storeId, 'frontend', true);
        try {
            $result = $this->_objectManager->get(HtmlReplacer::class)->replace($html);
        } finally {
            $emulation->stopEnvironmentEmulation();
        }

        $this->assertSame(
            1,
            preg_match('/<source[^>]*type="image\/webp"[^>]*srcset="([^"]+)"/', $result, $match),
            $result
        );
        $this->assertStringStartsWith(self::MEDIA_URL . self::IMAGE_PATH . '.webp', $match[1]);
    }

    private function resetStores(): void
    {
        foreach ($this->_objectManager->get(StoreManagerInterface::class)->getStores(true) as $store) {
            /** @var Store $store */
            $store->resetConfig();
        }
    }
}
