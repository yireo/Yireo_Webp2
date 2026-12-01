<?php declare(strict_types=1);

namespace Yireo\Webp2\Test\Unit\Template;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class NowdocTest extends TestCase
{
    #[DataProvider('getTemplateFiles')]
    public function testTemplateDoesNotUseNowdoc(string $file)
    {
        $this->assertDoesNotMatchRegularExpression(
            '/<<<\s*\'/',
            (string)file_get_contents($file),
            'Magento\'s HTML minifier only supports heredoc, not nowdoc: ' . $file
        );
    }

    public static function getTemplateFiles(): array
    {
        $viewDir = dirname(__DIR__, 3) . '/view';
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($viewDir));
        $files = [];
        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'phtml') {
                $files[$file->getPathname()] = [$file->getPathname()];
            }
        }

        return $files;
    }
}
