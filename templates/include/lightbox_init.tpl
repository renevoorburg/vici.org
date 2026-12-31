<link rel="stylesheet" href="/js/photoswipe/dist/photoswipe.css">
<link rel="stylesheet" href="/js/photoswipe-dynamic-caption-plugin/photoswipe-dynamic-caption-plugin.css">
<script type="module">
import PhotoSwipeLightbox from '/js/photoswipe/dist/photoswipe-lightbox.esm.js';
import PhotoSwipeDynamicCaption from '/js/photoswipe-dynamic-caption-plugin/dist/photoswipe-dynamic-caption-plugin.esm.min.js';

const lightbox = new PhotoSwipeLightbox({
  gallery: '#my-gallery',
  children: ':not([hidden]) > a[data-pswp-width]',
  bgOpacity: 1.0,
  pswpModule: () => import('/js/photoswipe/dist/photoswipe.esm.js'),
});

// Only correct swapped axes (EXIF rotation). Ignore rounding differences.
function rotatedHeight(width, height, img) {
    if (!img?.naturalWidth || !img.naturalHeight || !width || !height) return null;
    const ratio = img.naturalHeight / img.naturalWidth;
    if ((ratio - 1) * (height - width) >= 0) return null;
    if (Math.abs(ratio / (width / height) - 1) > 0.01) return null;
    return Math.round(width * ratio);
}

lightbox.addFilter('domItemData', (data, element) => {
    const height = rotatedHeight(data.width, data.height, element.querySelector('img'));
    if (height) data.h = data.height = height;
    return data;
});

// Neighbouring slides can be preloaded before their lazy thumbnails.
function checkSlideSize({ slide }) {
    const height = rotatedHeight(slide.width, slide.height, slide.content.element);
    if (height && height !== slide.height) {
        slide.content.height = slide.height = height;
        slide.resize();
    }
}
lightbox.on('afterSetContent', checkSlideSize);
lightbox.on('loadComplete', checkSlideSize);

// tells the page which photo was last in view, before the closing animation
lightbox.on('close', () => lightbox.pswp.currSlide?.data.element
    ?.dispatchEvent(new CustomEvent('lightboxclose', { bubbles: true })));

const captionPlugin = new PhotoSwipeDynamicCaption(lightbox, {
    type: 'auto',
    captionContent: (slide) => {
        const el = slide.data.element.querySelector('img')
        let html = el.getAttribute('alt') + '<br>'
        html += el.getAttribute('data-caption-creator') + ', ' + el.getAttribute('data-caption-license') + '<br>'
        html += '[ <a href="' + el.getAttribute('data-caption-link') + '">' + {$more_info_label|default:"more info"|@json_encode} + '</a> ]'
        return html;
    }
});

lightbox.init();
</script>