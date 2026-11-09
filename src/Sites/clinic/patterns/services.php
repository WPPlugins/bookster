<?php
/**
 * Title: Bookster Clinic V2 Services
 * Slug: bookster/clinic-v2-services
 * Categories: bookster, services
 * Description: A white treatments band with a soft primary eyebrow pill, a centred Fredoka display heading and a row of four gradient-edged service cards - title, blurb and a rounded photo.
 * Keywords: brandy, bookster, clinic, dental, services, treatments, cards
 * Viewport Width: 1920
 *
 * ANCHOR CONTRACT. The header's "Treatments" item points at `#services`, so the
 * root group carries that anchor verbatim. Renaming it ships a dead nav link.
 *
 * NO SLIDER. Figma draws a scroll rail under the row, but Brandy's block slider
 * only supports core/query and WooCommerce collections, so a `sliderSettings`
 * attribute on `bookster/service-collection` renders nothing. The collection's
 * own grid shows four columns on desktop and wraps to fewer on small screens.
 *
 * The card's 1.5px INSIDE stroke is a vertical #ECF0FF -> #FFFFFF gradient,
 * which the border support cannot express, so the frame is a gradient-painted
 * group with 1.5px of padding and a white radius-20.5px group inside it - two
 * native colour attributes instead of a CSS border-image. The outer group takes
 * `dimensions.minHeight:100%` and the inner `layout.selfStretch:fill` so every
 * card in the row is the same height whatever its blurb wraps to.
 *
 * SPACING OWNERSHIP: this band owns TOP 135 and BOTTOM 135. Figma's bands abut
 * (the content frame is VERTICAL with no itemSpacing) and the about-us band
 * ships paddingTop 0, so the 135 below this row is this band's own
 * paddingBottom - see the manifest's about-us "Owns: TOP 0" line.
 */
?>
<!-- wp:group {"metadata":{"name":"Bookster Clinic V2 Services","categories":["bookster","services"],"patternName":"bookster/clinic-v2-services"},"align":"full","style":{"spacing":{"blockGap":"0px","margin":{"top":"0","bottom":"0"},"padding":{"top":"135px","bottom":"135px"}}},"layout":{"type":"constrained","contentSize":"1440px"},"anchor":"services"} -->
<div class="wp-block-group alignfull" id="services" style="margin-top:0;margin-bottom:0;padding-top:135px;padding-bottom:135px"><!-- wp:group {"metadata":{"name":"Services title"},"style":{"spacing":{"blockGap":"0px","padding":{"left":"0","right":"0"}}},"layout":{"type":"constrained","contentSize":"854px"}} -->
<div class="wp-block-group" style="padding-right:0;padding-left:0"><!-- wp:brandy/badge {"style":{"color":{"background":"#3760F70D"},"border":{"radius":"100px"},"spacing":{"margin":{"top":"0","bottom":"0"},"padding":{"top":"12px","right":"16px","bottom":"12px","left":"16px"}},"typography":{"fontSize":"12px","fontWeight":"500","lineHeight":"0.6666667","letterSpacing":"1.2px","textTransform":"uppercase"}},"textColor":"brandy-primary"} -->
<div style="border-radius:100px;background-color:#3760F70D;margin-top:0;margin-bottom:0;padding-top:12px;padding-right:16px;padding-bottom:12px;padding-left:16px;font-size:12px;font-weight:500;letter-spacing:1.2px;line-height:0.6666667;text-transform:uppercase" class="wp-block-brandy-badge has-brandy-primary-color has-text-color has-background"><span class="brandy-badge__text">Our Services</span></div>
<!-- /wp:brandy/badge -->

<!-- wp:heading {"style":{"typography":{"fontSize":"54px","fontWeight":"500","lineHeight":"1.1111111","textAlign":"center"},"spacing":{"margin":{"top":"18.313px","bottom":"0"}},"@tablet":{"typography":{"fontSize":"40px"}},"@mobile":{"typography":{"fontSize":"32px"}}},"textColor":"brandy-foreground","fontFamily":"fredoka"} -->
<h2 class="wp-block-heading has-text-align-center has-brandy-foreground-color has-text-color has-fredoka-font-family" style="margin-top:18.313px;margin-bottom:0;font-size:54px;font-weight:500;line-height:1.1111111">Family Dental Care for Every Smile</h2>
<!-- /wp:heading --></div>
<!-- /wp:group -->

<!-- wp:bookster/service-collection {"queryId":"services-1","displayLayout":{"layout":"grid","columns":4},"perPage":4,"style":{"spacing":{"margin":{"top":"50px","bottom":"0"}}}} -->
<div style="margin-top:50px;margin-bottom:0" class="wp-block-bookster-service-collection"><!-- wp:bookster/service-template -->
<!-- wp:group {"metadata":{"name":"Service card"},"style":{"color":{"gradient":"linear-gradient(180deg,var(\u002d\u002dwp\u002d\u002dpreset\u002d\u002dcolor\u002d\u002dbrandy-border) 0%,var(\u002d\u002dwp\u002d\u002dpreset\u002d\u002dcolor\u002d\u002dwhite) 100%)"},"border":{"radius":"22px"},"dimensions":{"minHeight":"100%"},"spacing":{"blockGap":"0px","padding":{"top":"1.5px","right":"1.5px","bottom":"1.5px","left":"1.5px"}}},"layout":{"type":"flex","orientation":"vertical","justifyContent":"stretch","flexWrap":"nowrap"}} -->
<div class="wp-block-group has-background" style="border-radius:22px;background:linear-gradient(180deg,var(--wp--preset--color--brandy-border) 0%,var(--wp--preset--color--white) 100%);min-height:100%;padding-top:1.5px;padding-right:1.5px;padding-bottom:1.5px;padding-left:1.5px"><!-- wp:group {"metadata":{"name":"Service card body"},"style":{"border":{"radius":"20.5px"},"layout":{"selfStretch":"fill","flexSize":""},"spacing":{"blockGap":"0px","padding":{"top":"28.5px","right":"28.5px","bottom":"28.5px","left":"28.5px"}}},"backgroundColor":"white","layout":{"type":"flex","orientation":"vertical","justifyContent":"stretch","flexWrap":"nowrap"}} -->
<div class="wp-block-group has-white-background-color has-background" style="border-radius:20.5px;padding-top:28.5px;padding-right:28.5px;padding-bottom:28.5px;padding-left:28.5px"><!-- wp:heading {"level":3,"placeholder":"Service Name","metadata":{"bindings":{"content":{"source":"bookster/service","args":{"key":"name"}}}},"style":{"typography":{"fontSize":"24px","fontWeight":"500","lineHeight":"1.0833333"},"spacing":{"margin":{"top":"0","bottom":"0"}}},"textColor":"brandy-foreground","fontFamily":"fredoka"} -->
<h3 class="wp-block-heading has-brandy-foreground-color has-text-color has-fredoka-font-family" style="margin-top:0;margin-bottom:0;font-size:24px;font-weight:500;line-height:1.0833333"></h3>
<!-- /wp:heading -->

<!-- wp:group {"metadata":{"name":"Service blurb"},"style":{"layout":{"selfStretch":"fill","flexSize":""},"spacing":{"blockGap":"0px","margin":{"top":"9.688px","bottom":"0"}}},"layout":{"type":"default"}} -->
<div class="wp-block-group" style="margin-top:9.688px;margin-bottom:0"><!-- wp:paragraph {"placeholder":"Service Description","metadata":{"bindings":{"content":{"source":"bookster/service","args":{"key":"description"}}}},"style":{"typography":{"fontSize":"16px","lineHeight":"1.375"},"spacing":{"margin":{"top":"0","bottom":"0"}}},"textColor":"brandy-foreground","fontFamily":"fredoka"} -->
<p class="has-brandy-foreground-color has-text-color has-fredoka-font-family" style="margin-top:0;margin-bottom:0;font-size:16px;line-height:1.375"></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->

<!-- wp:group {"metadata":{"name":"Service photo"},"style":{"spacing":{"blockGap":"0px","margin":{"top":"25px","bottom":"0"}}},"layout":{"type":"default"}} -->
<div class="wp-block-group" style="margin-top:25px;margin-bottom:0"><!-- wp:image {"width":"100%","height":"200px","scale":"cover","metadata":{"bindings":{"url":{"source":"bookster/service","args":{"key":"image"}},"alt":{"source":"bookster/service","args":{"key":"name"}}}},"style":{"border":{"radius":"16px"}}} -->
<figure class="wp-block-image is-resized has-custom-border"><img alt="" style="border-radius:16px;object-fit:cover;width:100%;height:200px"/></figure>
<!-- /wp:image --></div>
<!-- /wp:group --></div>
<!-- /wp:group --></div>
<!-- /wp:group -->
<!-- /wp:bookster/service-template --></div>
<!-- /wp:bookster/service-collection --></div>
<!-- /wp:group -->