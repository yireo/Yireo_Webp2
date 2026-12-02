<?php declare(strict_types=1);

namespace Yireo\Webp2\Test\Integration\Template;

use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\View\Template\Html\Minifier;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MinifiedTemplateTest extends TestCase
{
    #[DataProvider('getTemplates')]
    public function testIfMinifiedTemplateIsValidPhp(string $template)
    {
        $minifiedFile = $this->minify($template);
        token_get_all((string)file_get_contents($minifiedFile), TOKEN_PARSE);
        $this->addToAssertionCount(1);
    }

    #[DataProvider('getHyvaTemplates')]
    public function testIfMinifiedHyvaTemplateRendersSameScript(string $template, string $expectedScript)
    {
        $originalOutput = $this->render($this->getTemplateFile($template));
        $minifiedOutput = $this->render($this->minify($template));

        $this->assertStringContainsString($expectedScript, $minifiedOutput);
        $this->assertSame(trim($originalOutput, " \f\n\r\t\v\x00"), trim($minifiedOutput, " \f\n\r\t\v\x00"));
    }

    public static function getTemplates(): array
    {
        $templates = [
            'adminhtml/templates/funding.phtml',
            'frontend/templates/test/image_with_custom_style.phtml',
            'frontend/templates/test/multiple_existing_picturesets.phtml',
            'frontend/templates/test/multiple_images.phtml',
            'frontend/templates/test/multiple_images_same.phtml',
            'frontend/templates/test/srcset_with_invalid_descriptor.phtml',
            'frontend/templates/test/srcset_with_resize_query.phtml',
            'frontend/templates/test/unknown_image.phtml',
        ];

        foreach (self::getHyvaTemplates() as $hyvaTemplate) {
            $templates[] = $hyvaTemplate[0];
        }

        return array_map(fn (string $template) => [$template], $templates);
    }

    public static function getHyvaTemplates(): array
    {
        return [
            ['frontend/templates/hyva/add-webp-class-to-body.phtml', 'function hasWebP()'],
            ['frontend/templates/hyva/gallery-additions.phtml', 'yireoWebp2ReplaceImage'],
            ['frontend/templates/hyva/minicart-webp-images.phtml', "addEventListener('private-content-loaded'"],
            [
                'frontend/templates/hyva/product-list-image-webp.phtml',
                'var attributePattern = /^(?:@|x-on:)update-gallery-(\d+)(?:\.|$)/;'
            ],
        ];
    }

    private function minify(string $template): string
    {
        $minifier = Bootstrap::getObjectManager()->get(Minifier::class);
        $file = $this->getTemplateFile($template);
        $minifier->minify($file);

        return $minifier->getPathToMinified($file);
    }

    private function getTemplateFile(string $template): string
    {
        $componentRegistrar = Bootstrap::getObjectManager()->get(ComponentRegistrar::class);
        $moduleDir = $componentRegistrar->getPath(ComponentRegistrar::MODULE, 'Yireo_Webp2');
        $file = $moduleDir . '/view/' . $template;
        $this->assertFileExists($file);

        return $file;
    }

    private function render(string $file): string
    {
        $secureRenderer = new class {
            public function renderTag(string $tag, array $attributes, string $content, bool $textContent): string
            {
                return '<' . $tag . '>' . $content . '</' . $tag . '>';
            }
        };

        ob_start();
        (static function (string $file, object $secureRenderer) {
            include $file;
        })($file, $secureRenderer);

        return (string)ob_get_clean();
    }
}
