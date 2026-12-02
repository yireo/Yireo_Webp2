<?php

declare(strict_types=1);

namespace Yireo\Webp2\Test\Eris\Config;

use Eris\Generators;
use Eris\TestTrait;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;
use Yireo\NextGenImages\Config\Config as NextGenImagesConfig;
use Yireo\Webp2\Config\Config;

final class JpegQualityPropertyTest extends TestCase
{
    use TestTrait;

    public function testAutoLimitDoesNotChangeTheConfiguredQualityCeiling(): void
    {
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $nextGenImages = $this->createStub(NextGenImagesConfig::class);

        $this->forAll(Generators::choose(-100, 200))->then(function (int $quality) use (
            $storeManager,
            $nextGenImages
        ): void {
            foreach ([false, true] as $autoLimit) {
                $settings = [
                    'yireo_webp2/settings/quality_level' => (string)$quality,
                    'yireo_webp2/settings/auto_limit' => (string)(int)$autoLimit,
                ];
                $scopeConfig = $this->createStub(ScopeConfigInterface::class);
                $scopeConfig->method('getValue')->willReturnCallback(static fn (string $path) => $settings[$path]);
                $config = new Config($scopeConfig, $storeManager, $nextGenImages);

                self::assertSame($autoLimit, $config->isAutoLimit());
                self::assertSame(max(1, min(100, $quality)), $config->getQualityLevel());
            }
        });
    }
}
