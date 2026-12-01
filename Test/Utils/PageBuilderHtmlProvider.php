<?php
declare(strict_types=1);

namespace Yireo\Webp2\Test\Utils;

use Magento\Framework\Filter\Template as TemplateFilter;
use Magento\Framework\View\Asset\Repository as AssetRepository;
use Magento\Framework\View\Element\Block\ArgumentInterface;

class PageBuilderHtmlProvider implements ArgumentInterface
{
    private TemplateFilter $templateFilter;
    private AssetRepository $assetRepository;

    public function __construct(
        TemplateFilter $templateFilter,
        AssetRepository $assetRepository
    ) {
        $this->templateFilter = $templateFilter;
        $this->assetRepository = $assetRepository;
    }

    public function getBannerHtml(): string
    {
        $backgroundImages = (string)json_encode([
            'desktop_image' => $this->assetRepository->getUrl('Yireo_Webp2::images/test/goku.jpg'),
            'mobile_image' => $this->assetRepository->getUrl('Yireo_Webp2::images/test/flowers.jpg'),
        ], JSON_UNESCAPED_SLASHES);

        $html = '<div data-content-type="banner" data-appearance="poster" data-element="main">'
            .'<div class="pagebuilder-banner-wrapper" data-background-images="'
            .htmlspecialchars(addslashes($backgroundImages), ENT_QUOTES)
            .'" data-background-type="image" data-element="wrapper" style="min-height: 300px;"></div>'
            .'</div>';

        return $this->templateFilter->filter($html);
    }
}
