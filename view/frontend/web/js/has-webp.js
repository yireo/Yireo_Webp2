define([], function () {
    'use strict';

    var result = null;

    return function hasWebP() {
        if (result !== null) {
            return result;
        }

        var elem = document.createElement('canvas');
        result = !!(elem.getContext && elem.getContext('2d'))
            && elem.toDataURL('image/webp').indexOf('data:image/webp') === 0;

        return result;
    }
});
