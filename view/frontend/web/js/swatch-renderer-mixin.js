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

                var webpImage = this._getWebpSourceUrl(this.element.parents('.product-item-info'));
                if (webpImage) {
                    this.options.mediaGalleryInitial = [{'img': webpImage}];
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

                context.find('.product-image-photo').closest('picture').find('source').remove();
            },

            _getWebpSourceUrl: function ($container) {
                var srcset = $container.find('.product-image-photo').closest('picture')
                    .find('source[type="image/webp"]').first().attr('srcset');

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
