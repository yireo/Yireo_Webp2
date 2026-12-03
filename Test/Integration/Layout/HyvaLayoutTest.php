<?php declare(strict_types=1);

namespace Yireo\Webp2\Test\Integration\Layout;

use Magento\Framework\View\LayoutInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @magentoAppArea frontend
 */
class HyvaLayoutTest extends TestCase
{
    #[DataProvider('getHandles')]
    public function testIfHyvaHandlesAddBlocksToContent(array $handles, array $expectedBlocks, array $unexpectedBlocks)
    {
        $layoutUpdate = Bootstrap::getObjectManager()->create(LayoutInterface::class)->getUpdate();
        $layoutUpdate->addHandle($handles);
        $layoutUpdate->load();
        $xml = $layoutUpdate->asSimplexml();

        foreach ($expectedBlocks as $blockName => $template) {
            $blocks = $xml->xpath('//referenceContainer[@name="content"]/block[@name="' . $blockName . '"]');
            $this->assertCount(1, $blocks, 'Block "' . $blockName . '" in handles "' . implode(', ', $handles) . '"');
            $this->assertSame($template, (string)$blocks[0]['template']);
        }

        foreach ($unexpectedBlocks as $blockName) {
            $this->assertCount(0, $xml->xpath('//block[@name="' . $blockName . '"]'), 'Block "' . $blockName . '" in handles "' . implode(', ', $handles) . '"');
        }
    }

    public static function getHandles(): array
    {
        $hyvaBlocks = [
            'yireo_webp2.minicart-webp-images' => 'Yireo_Webp2::hyva/minicart-webp-images.phtml',
            'yireo_webp2.product-list-image-webp' => 'Yireo_Webp2::hyva/product-list-image-webp.phtml',
            'yireo_webp2.add-webp-class-to-body' => 'Yireo_Webp2::hyva/add-webp-class-to-body.phtml',
            'yireo_webp2.gallery-additions' => 'Yireo_Webp2::hyva/gallery-additions.phtml',
        ];

        return [
            'hyva_default' => [['hyva_default'], $hyvaBlocks, []],
            'hyva_catalog_product_view' => [['hyva_default', 'hyva_catalog_product_view'], $hyvaBlocks, []],
            'hyva_catalog_category_view' => [['hyva_default', 'hyva_catalog_category_view'], $hyvaBlocks, []],
            'hyva_catalogsearch_result_index' => [['hyva_default', 'hyva_catalogsearch_result_index'], $hyvaBlocks, []],
            'default' => [['default'], [], array_keys($hyvaBlocks)],
        ];
    }
}
