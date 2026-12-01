<?php declare(strict_types=1);

namespace Yireo\Webp2\Test\Integration\Convertor;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\RemoteStorage\Model\Config as RemoteStorageConfig;
use Yireo\NextGenImages\Exception\ConvertorException;
use Yireo\NextGenImages\Image\Image;
use Yireo\NextGenImages\Image\TargetImageFactory;
use Yireo\Webp2\Convertor\Convertor;
use Yireo\Webp2\Test\Integration\Common;

class RemoteStorageTmpCopyTest extends Common
{
    private array $folders = [];

    protected function tearDown(): void
    {
        foreach ($this->folders as $folder) {
            foreach (glob($folder . '/*') ?: [] as $file) {
                unlink($file);
            }

            rmdir($folder);
        }

        parent::tearDown();
    }

    /**
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/enabled 1
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/convert_images 1
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/target_directory same_as_source
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/hash 0
     * @magentoConfigFixture current_store yireo_webp2/settings/enabled 1
     */
    public function testIfTmpCopyOfCatalogImageIsConvertedWithRemoteStorage()
    {
        $imagePath = $this->fixtureTmpImage('media/catalog/product/yireo_webp2_test');

        $webpImage = $this->getConvertor(true)
            ->convertImage(new Image($imagePath, '/media/catalog/product/yireo_webp2_test/flowers.jpg'));

        $this->assertSame(dirname($imagePath) . '/flowers.jpg.webp', $webpImage->getPath());
        $this->assertFileExists($webpImage->getPath());
    }

    /**
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/enabled 1
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/convert_images 1
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/target_directory same_as_source
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/hash 0
     * @magentoConfigFixture current_store yireo_webp2/settings/enabled 1
     */
    public function testIfTmpCopyOfCustomerImageIsNotConvertedWithRemoteStorage()
    {
        $imagePath = $this->fixtureTmpImage('media/customer/yireo_webp2_test');

        $this->assertNotConverted(
            $this->getConvertor(true),
            new Image($imagePath, '/media/customer/yireo_webp2_test/flowers.jpg'),
            'is inside a protected media folder'
        );
    }

    /**
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/enabled 1
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/convert_images 1
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/target_directory same_as_source
     * @magentoConfigFixture current_store yireo_nextgenimages/settings/hash 0
     * @magentoConfigFixture current_store yireo_webp2/settings/enabled 1
     */
    public function testIfTmpCopyOfCatalogImageIsNotConvertedWithoutRemoteStorage()
    {
        $imagePath = $this->fixtureTmpImage('media/catalog/product/yireo_webp2_test');

        $this->assertNotConverted(
            $this->getConvertor(false),
            new Image($imagePath, '/media/catalog/product/yireo_webp2_test/flowers.jpg'),
            'is outside of the media and static folders'
        );
    }

    private function assertNotConverted(Convertor $convertor, Image $image, string $expectedMessage): void
    {
        try {
            $convertor->convertImage($image);
            $this->fail('Expected a ConvertorException');
        } catch (ConvertorException $exception) {
            $this->assertStringContainsString($expectedMessage, $exception->getMessage());
        }

        $this->assertFileDoesNotExist(dirname($image->getPath()) . '/flowers.jpg.webp');
    }

    private function getConvertor(bool $remoteStorageEnabled): Convertor
    {
        $remoteStorageConfig = $this->createMock(RemoteStorageConfig::class);
        $remoteStorageConfig->method('isEnabled')->willReturn($remoteStorageEnabled);

        $targetImageFactory = $this->createMock(TargetImageFactory::class);
        $targetImageFactory->method('create')->willReturnCallback(function (Image $image, string $suffix) {
            return new Image($image->getPath() . '.' . $suffix, $image->getUrl() . '.' . $suffix);
        });

        return $this->_objectManager->create(Convertor::class, [
            'remoteStorageConfig' => $remoteStorageConfig,
            'targetImageFactory' => $targetImageFactory,
        ]);
    }

    private function fixtureTmpImage(string $subfolder): string
    {
        $tmpFolder = $this->_objectManager->get(DirectoryList::class)->getPath(DirectoryList::TMP);
        $folder = $tmpFolder . '/' . $subfolder;
        if (!is_dir($folder)) {
            mkdir($folder, 0777, true);
        }

        $this->folders[] = $folder;

        $modulePath = $this->_objectManager->get(ComponentRegistrar::class)
            ->getPath(ComponentRegistrar::MODULE, 'Yireo_Webp2');
        $imagePath = $folder . '/flowers.jpg';
        copy($modulePath . '/view/frontend/web/images/test/flowers.jpg', $imagePath);

        return $imagePath;
    }
}
