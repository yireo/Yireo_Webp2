define([
    'jquery',
    'underscore',
    './has-webp'
], function ($, _, hasWebP) {
    'use strict';

    var mixin = {
        update: function (updatedCart) {
            if (hasWebP()) {
                updatedCart = this._replaceItemImagesWithWebp(updatedCart);
            }

            return this._super(updatedCart);
        },

        _replaceItemImagesWithWebp: function (cart) {
            if (!cart || !_.isArray(cart.items)) {
                return cart;
            }

            return $.extend({}, cart, {
                items: _.map(cart.items, function (item) {
                    if (!item || !item.product_image || !item.product_image.src_webp) {
                        return item;
                    }

                    return $.extend({}, item, {
                        product_image: $.extend({}, item.product_image, {
                            src: item.product_image.src_webp
                        })
                    });
                })
            });
        }
    };

    return function (target) {
        return target.extend(mixin);
    };
});
