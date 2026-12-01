<?php declare(strict_types=1);

namespace Yireo\Webp2\Test\Integration;

class SrcSetWithResizeQueryTest extends Common
{
    /**
     * @magentoAdminConfigFixture yireo_nextgenimages/settings/enabled 1
     * @magentoAdminConfigFixture yireo_nextgenimages/settings/convert_images 1
     * @magentoAdminConfigFixture yireo_webp2/settings/enabled 1
     * @magentoConfigFixture current_store yireo_webp2/settings/test_pages 1
     */
    public function testIfResizeQueryParametersArePreservedInWebpSource(): void
    {
        $this->fixtureImageFiles();

        $this->getRequest()->setParam('case', 'srcset_with_resize_query');
        $this->dispatch('webp/test/images');
        $this->assertSame(200, $this->getResponse()->getHttpResponseCode());

        $body = (string)$this->getResponse()->getBody();
        $this->assertSame(1, preg_match('/<source[^>]*type="image\/webp"[^>]*>/', $body, $match), $body);

        $source = html_entity_decode($match[0]);
        $this->assertMatchesRegularExpression(
            '/\.jpg\.webp\?width=100&height=100&image-type=small_image 1x/',
            $source
        );
        $this->assertMatchesRegularExpression(
            '/\.jpg\.webp\?width=200&height=200&image-type=small_image 2x/',
            $source
        );
        $this->assertDoesNotMatchRegularExpression('/\.jpg(?!\.webp)/', $source);
    }
}
