<?php
/**
 * Title: Bookster Spa Services List
 * Slug: bookster/spa-services-list
 * Categories: bookster, services
 * Description: A centred display heading over up to seven live service rows on the page ground - a pill-cropped thumbnail, the service name, its description and a From price, and an outline booking pill flush right - each row closed by a dashed hairline, and the band closed by a "View all services" text link with a caret.
 * Keywords: brandy, bookster, spa, services, service list, treatments, pricing, booking, menu, rows, service collection
 * Viewport Width: 1920
 *
 * LIVE BOOKING DATA. Every row is one row of the Bookster services table,
 * rendered through `bookster/service-collection` in list layout; nothing here
 * names a service, a price or a photograph. Copy, prices and thumbnails come
 * from `sections.services` in `../site.json`, imported by the Setup Wizard. The collection lists
 * `service_category_id ASC, position ASC`, so the seven rows are the seven
 * fixture services in drawn order; a merchant with more services sees the
 * first seven.
 *
 * "From" is drawn copy beside the live price, which Bookster prints with the
 * store's decimals. The drawn row asks for three lines of copy under
 * Signature Spa Journeys; a service description is plain escaped text with no
 * line breaks, so the fixture writes it as one sentence.
 */
?>

<!-- wp:group {"metadata":{"name":"Brandy Spa Services","categories":["bookster","services"],"patternName":"bookster/spa-services-list"},"align":"full","style":{"spacing":{"padding":{"top":"83.208px","bottom":"0"}}},"layout":{"type":"constrained","contentSize":"1440px"},"anchor":"services-list"} -->
<div class="wp-block-group alignfull" id="services-list" style="padding-top:83.208px;padding-bottom:0"><!-- wp:group {"metadata":{"name":"Services column"},"style":{"spacing":{"blockGap":"15px"},"css":"\u0026{container-type:inline-size}"},"layout":{"type":"default"}} -->
<div class="wp-block-group has-custom-css"><!-- wp:heading {"style":{"typography":{"fontSize":"clamp(30px,4.4444cqw,64px)","lineHeight":"1.09375","fontWeight":"700","textAlign":"center"}},"textColor":"brandy-foreground","fontFamily":"unna"} -->
<h2 class="wp-block-heading has-text-align-center has-brandy-foreground-color has-text-color has-unna-font-family" style="font-size:clamp(30px,4.4444cqw,64px);font-weight:700;line-height:1.09375">Your Journey to Wellness Begins Here</h2>
<!-- /wp:heading -->

<!-- wp:bookster/service-collection {"queryId":"spa-services-1","displayLayout":{"layout":"list"},"perPage":7,"style":{"css":"& .wp-block-bookster-service-template{grid-gap:0!important}& .wp-block-bookster-service-template h3{flex:0 0 249.5px}"}} -->
<div class="wp-block-bookster-service-collection has-custom-css"><!-- wp:bookster/service-template -->
<!-- wp:columns {"verticalAlignment":"center","metadata":{"name":"Service row"},"style":{"spacing":{"padding":{"top":"50px","bottom":"49px"},"blockGap":{"top":"20px","left":"6.9444%"},"margin":{"top":"0","bottom":"0"}},"border":{"bottom":{"color":"var:preset|color|brandy-border","style":"dashed","width":"1px"}}}} -->
<div class="wp-block-columns are-vertically-aligned-center" style="border-bottom-color:var(--wp--preset--color--brandy-border);border-bottom-style:dashed;border-bottom-width:1px;margin-top:0;margin-bottom:0;padding-top:50px;padding-bottom:49px"><!-- wp:column {"verticalAlignment":"center","width":"460px","style":{"spacing":{"blockGap":{"top":"12px","left":"30px"}}},"layout":{"type":"flex","flexWrap":"wrap","verticalAlignment":"center"}} -->
<div class="wp-block-column is-vertically-aligned-center" style="flex-basis:460px"><!-- wp:image {"width":"180px","height":"100px","scale":"cover","metadata":{"bindings":{"url":{"source":"bookster/service","args":{"key":"image"}},"alt":{"source":"bookster/service","args":{"key":"name"}}}},"style":{"border":{"radius":"100px"}}} -->
<figure class="wp-block-image is-resized has-custom-border"><img alt="" style="border-radius:100px;object-fit:cover;width:180px;height:100px"/></figure>
<!-- /wp:image -->

<!-- wp:heading {"level":3,"placeholder":"Service Name","metadata":{"bindings":{"content":{"source":"bookster/service","args":{"key":"name"}}}},"style":{"typography":{"fontSize":"24px","fontWeight":"500","lineHeight":"1.4167"},"spacing":{"margin":{"top":"0","bottom":"0"}}},"textColor":"brandy-foreground","fontFamily":"fredoka"} -->
<h3 class="wp-block-heading has-brandy-foreground-color has-text-color has-fredoka-font-family" style="margin-top:0;margin-bottom:0;font-size:24px;font-weight:500;line-height:1.4167"></h3>
<!-- /wp:heading --></div>
<!-- /wp:column -->

<!-- wp:column {"verticalAlignment":"center","style":{"spacing":{"blockGap":"11.024px"}},"layout":{"type":"default"}} -->
<div class="wp-block-column is-vertically-aligned-center"><!-- wp:paragraph {"placeholder":"Service Description","metadata":{"bindings":{"content":{"source":"bookster/service","args":{"key":"description"}}}},"style":{"typography":{"fontSize":"16px","lineHeight":"1.25"}},"textColor":"brandy-muted-foreground"} -->
<p class="has-brandy-muted-foreground-color has-text-color" style="font-size:16px;line-height:1.25"></p>
<!-- /wp:paragraph -->

<!-- wp:group {"metadata":{"name":"Price"},"style":{"spacing":{"blockGap":"0.28em"}},"layout":{"type":"flex","flexWrap":"nowrap","verticalAlignment":"center"}} -->
<div class="wp-block-group"><!-- wp:paragraph {"style":{"typography":{"fontSize":"16px","lineHeight":"1.25","fontWeight":"500"}},"textColor":"brandy-foreground"} -->
<p class="has-brandy-foreground-color has-text-color" style="font-size:16px;font-weight:500;line-height:1.25">From</p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"placeholder":"Service Price","metadata":{"bindings":{"content":{"source":"bookster/service","args":{"key":"price","format":"currency"}}}},"style":{"typography":{"fontSize":"16px","fontWeight":"500","lineHeight":"1.25"}},"textColor":"brandy-foreground"} -->
<p class="has-brandy-foreground-color has-text-color" style="font-size:16px;font-weight:500;line-height:1.25"></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group --></div>
<!-- /wp:column -->

<!-- wp:column {"verticalAlignment":"center","width":"124px"} -->
<div class="wp-block-column is-vertically-aligned-center" style="flex-basis:124px"><!-- wp:buttons -->
<div class="wp-block-buttons"><!-- wp:button {"tagName":"button","className":"bookster-booking-button is-style-outline"} -->
<div class="wp-block-button bookster-booking-button is-style-outline"><button type="button" class="wp-block-button__link wp-element-button">Booking now</button></div>
<!-- /wp:button --></div>
<!-- /wp:buttons --></div>
<!-- /wp:column --></div>
<!-- /wp:columns -->
<!-- /wp:bookster/service-template --></div>
<!-- /wp:bookster/service-collection -->

<!-- wp:group {"metadata":{"name":"View all services"},"style":{"spacing":{"blockGap":"6px","margin":{"top":"29.024px"}}},"layout":{"type":"flex","flexWrap":"nowrap","justifyContent":"left","verticalAlignment":"bottom"}} -->
<div class="wp-block-group" style="margin-top:29.024px"><!-- wp:paragraph {"style":{"typography":{"fontSize":"16px","lineHeight":"0.75","fontWeight":"500"}},"textColor":"brandy-primary"} -->
<p class="has-brandy-primary-color has-text-color" style="font-size:16px;font-weight:500;line-height:0.75">View all services</p>
<!-- /wp:paragraph -->

<!-- wp:brandy/icon {"iconName":"caret-right","style":{"typography":{"fontSize":"14px"},"spacing":{"margin":{"left":"-4.8125px","bottom":"-2.97px"}}},"textColor":"brandy-primary"} -->
<div class="wp-block-brandy-icon has-brandy-primary-color has-text-color" style="margin-bottom:-2.97px;margin-left:-4.8125px;font-size:14px"> <i class="ph ph-caret-right"></i></div>
<!-- /wp:brandy/icon --></div>
<!-- /wp:group --></div>
<!-- /wp:group --></div>
<!-- /wp:group -->
