<?php declare(strict_types=1);

namespace Yireo\Webp2\Test\Integration\Convertor;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Component\ComponentRegistrar;
use Yireo\NextGenImages\Exception\ConvertorException;
use Yireo\NextGenImages\Image\Image;
use Yireo\Webp2\Convertor\Convertor;
use Yireo\Webp2\Test\Integration\Common;

class ProtectedPathTest extends Common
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
    public function testIfImageInCatalogMediaFolderIsConverted()
    {
        $imagePath = $this->fixtureMediaImage('catalog/product/yireo_webp2_test');

        $webpImage = $this->_objectManager->get(Convertor::class)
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
    public function testIfImageInCustomerMediaFolderIsNotConverted()
    {
        $imagePath = $this->fixtureMediaImage('customer/yireo_webp2_test');

        try {
            $this->_objectManager->get(Convertor::class)
                ->convertImage(new Image($imagePath, '/media/customer/yireo_webp2_test/flowers.jpg'));
            $this->fail('Expected a ConvertorException for a protected media folder');
        } catch (ConvertorException $exception) {
            $this->assertStringContainsString('is inside a protected media folder', $exception->getMessage());
        }

        $this->assertFileDoesNotExist(dirname($imagePath) . '/flowers.jpg.webp');
    }

    private function fixtureMediaImage(string $subfolder): string
    {
        $mediaFolder = $this->_objectManager->get(DirectoryList::class)->getPath(DirectoryList::MEDIA);
        $folder = $mediaFolder . '/' . $subfolder;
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
