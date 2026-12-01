define([
    'jquery',
    'underscore',
    './has-webp',
    "domReady!"
], function ($, _, hasWebP) {
    'use strict';

    return function (widget) {
        $.widget('mage.SwatchRenderer', widget, {
            _init: function () {
                if (hasWebP() && this.options.jsonConfig && !_.isEmpty(this.options.jsonConfig.images)) {
                    $.each(this.options.jsonConfig.images, (function (key, imagesData) {
                        $.each(imagesData, (function (key, imageData) {
                            this._replaceImageData(imageData);
                        }).bind(this));
                    }).bind(this));
                }

                this._super();
            },

            _create: function () {
                this._super();

                if (!hasWebP() || this._determineProductData().isInProductView) {
                    return;
                }

                var $container = this.element.parents('.product-item-info'),
                    webpImage = this._getWebpSourceUrl($container);

                if (webpImage) {
                    this.options.mediaGalleryInitial = [{'img': webpImage}];
                    this._webpInitialSrcset = this._getWebpSource($container).attr('srcset');
                }
            },

            _ProductMediaCallback: function ($this, response, isInProductView) {
                if (hasWebP()) {
                    this._replaceImageData(response);
                    if (response.gallery) {
                        $.each(response.gallery, (function (key, galleryImage) {
                            this._replaceImageData(galleryImage);
                        }).bind(this));
                    }
                }

                this._super($this, response, isInProductView);
            },

            updateBaseImage: function (images, context, isInProductView) {
                this._super(images, context, isInProductView);

                if (isInProductView) {
                    return;
                }

                var $sources = context.find('.product-image-photo').closest('picture').find('source'),
                    image = images && images[0] ? images[0].img : '';

                if (!image) {
                    return;
                }

                if (!/\.webp(\?|$)/i.test(image)) {
                    $sources.remove();
                    return;
                }

                $sources.filter('[type="image/webp"]').attr('srcset', this._getWebpSrcset(image));
                $sources.not('[type="image/webp"]').remove();
            },

            _getWebpSrcset: function (image) {
                var initial = this.options.mediaGalleryInitial;

                if (this._webpInitialSrcset && initial && initial[0] && initial[0].img === image) {
                    return this._webpInitialSrcset;
                }

                return image;
            },

            _getWebpSource: function ($container) {
                return $container.find('.product-image-photo').closest('picture')
                    .find('source[type="image/webp"]').first();
            },

            _getWebpSourceUrl: function ($container) {
                var srcset = this._getWebpSource($container).attr('srcset');

                if (!srcset) {
                    return '';
                }

                return srcset.split(',')[0].trim().split(/\s+/)[0];
            },

            _replaceImageData: function (imageData) {
                if (_.isEmpty(imageData)) {
                    return imageData;
                }

                for (const [key, value] of Object.entries(imageData)) {
                    if (imageData[key + '_webp']) {
                        imageData[key] = imageData[key + '_webp'];
                    }
                }

                return imageData;
            }
        });

        return $.mage.SwatchRenderer;
    }
});
