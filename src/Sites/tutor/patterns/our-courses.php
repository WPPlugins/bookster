<?php
/**
 * Title: Bookster Tutor Our Courses
 * Slug: bookster/tutor-our-courses
 * Categories: bookster, services
 * Description: A transparent full bleed band: a grey Our Courses pill over a centred Lora display heading, then a grid of white outlined course cards pulled live from the niche's imported Bookster services - a photo with a floating category chip, the course title, its description, a duration pill, a dashed rule and a footer of price and a Book Now pill. Prev and next arrows flank the row on the content column edges.
 * Keywords: brandy, bookster, tutor, courses, services, collection, cards, slider, carousel, rail, price, booking
 * Viewport Width: 1920
 *
 * LIVE COURSES, NOT STATIC CARDS. The four cards are one authored card inside
 * `bookster/service-collection` > `bookster/service-template`, repeated once per
 * imported service. Titles, descriptions, prices, photos and the category chip
 * come from `sections.services` in `../site.json`, NOT from this file.
 *
 * The tutor avatar + name row the design draws is left out: a service card has
 * no block for the agents who teach it. The struck price is the price binding's
 * `compare` format (its discount label hidden), the gold star is the course's
 * `badges`, and the second chip ("Intermediate", "Grade 7") is its `tags`. The
 * first chip, "4 weeks", is the same on every drawn card, so it stays static.
 *
 * ONE CATEGORY PER COURSE, IN DRAWN ORDER. The chip on the photo is the
 * service's CATEGORY, so each drawn course has its own category. The collection
 * sorts by `service_category_id ASC, position ASC`, so the file's category
 * order is the drawn order and the four drawn courses fill the first row.
 *
 * NO SLIDER. Figma draws a rail with arrows, but Brandy's block slider only
 * supports core/query and WooCommerce collections, so a `sliderSettings`
 * attribute on `bookster/service-collection` renders nothing. The collection's
 * own grid wraps the cards on small screens.
 */
?>
<!-- wp:group {"metadata":{"name":"Bookster Tutor Our Courses","categories":["bookster","services"],"patternName":"bookster/tutor-our-courses"},"align":"full","style":{"spacing":{"blockGap":"38.3px","padding":{"top":"135px","right":"max(25px, min(55px, 6.4vw))","bottom":"0px","left":"max(25px, min(55px, 6.4vw))"}}},"layout":{"type":"constrained","contentSize":"1440px"},"anchor":"our-courses"} -->
<div class="wp-block-group alignfull" id="our-courses" style="padding-top:135px;padding-right:max(25px, min(55px, 6.4vw));padding-bottom:0px;padding-left:max(25px, min(55px, 6.4vw))"><!-- wp:group {"metadata":{"name":"Section title"},"style":{"spacing":{"blockGap":"17.7px"}},"layout":{"type":"flex","orientation":"vertical","justifyContent":"center"}} -->
<div class="wp-block-group"><!-- wp:brandy/badge {"metadata":{"name":"Section eyebrow"},"style":{"spacing":{"padding":{"top":"10px","right":"12px","bottom":"10px","left":"12px"}},"border":{"radius":"100px"},"typography":{"fontSize":"14px","fontWeight":"500","lineHeight":"0.714286","letterSpacing":"2px","textTransform":"uppercase"}},"backgroundColor":"brandy-gray-3","textColor":"brandy-foreground"} -->
<div style="border-radius:100px;padding-top:10px;padding-right:12px;padding-bottom:10px;padding-left:12px;font-size:14px;font-weight:500;letter-spacing:2px;line-height:0.714286;text-transform:uppercase" class="wp-block-brandy-badge has-brandy-foreground-color has-brandy-gray-3-background-color has-text-color has-background"><span class="brandy-badge__text">Our courses</span></div>
<!-- /wp:brandy/badge -->

<!-- wp:heading {"style":{"typography":{"fontSize":"46px","fontWeight":"600","lineHeight":"1.217391","textAlign":"center"},"spacing":{"margin":{"top":"0","bottom":"0"}},"@tablet":{"typography":{"fontSize":"36px"}},"@mobile":{"typography":{"fontSize":"28px"}}}} -->
<h2 class="wp-block-heading has-text-align-center" style="margin-top:0;margin-bottom:0;font-size:46px;font-weight:600;line-height:1.217391">What You Can Learn</h2>
<!-- /wp:heading --></div>
<!-- /wp:group -->

<!-- wp:bookster/service-collection {"queryId":"courses-1","displayLayout":{"layout":"grid","columns":4},"perPage":4,"style":{"css":"&{container-type:inline-size}& .bookster-record-list{gap:6px}& .wp-block-bookster-tags .bookster-record-list__item{border:1px solid var(\u002d\u002dwp\u002d\u002dpreset\u002d\u002dcolor\u002d\u002dbrandy-border);border-radius:100px;padding:5px 9px;font-size:14px;line-height:1.142857;white-space:nowrap}& .wp-block-bookster-badges .bookster-record-list__item{border:0;border-radius:6px;background:var(\u002d\u002dwp\u002d\u002dpreset\u002d\u002dcolor\u002d\u002dwhite);box-shadow:var(\u002d\u002dwp\u002d\u002dpreset\u002d\u002dshadow\u002d\u002dshadow-2);padding:5px 8px;font-size:12px;font-weight:600}& .wp-block-bookster-badges .bookster-record-list__item::before{content:\"\\2605\";color:#F5B301;margin-inline-end:4px}& .tutor-course-price{display:flex;align-items:baseline;gap:8px}& .tutor-course-price .bookster-price-compare{order:1;font-size:14px;font-weight:400;color:var(\u002d\u002dwp\u002d\u002dpreset\u002d\u002dcolor\u002d\u002dbrandy-muted-foreground)}& .tutor-course-price .bookster-price-discount{display:none}& .wp-block-bookster-service-template{grid-template-columns:repeat(auto-fit,minmax(min(100%,300px),1fr))!important}"}} -->
<div class="wp-block-bookster-service-collection has-custom-css"><!-- wp:bookster/service-template -->
<!-- wp:group {"metadata":{"name":"Course card"},"style":{"border":{"radius":"30px","width":"1px"},"shadow":"var:preset|shadow|shadow-1","dimensions":{"minHeight":"100%"},"spacing":{"blockGap":"17.94px","padding":{"top":"29px","right":"29px","bottom":"29px","left":"29px"}}},"backgroundColor":"white","borderColor":"brandy-foreground","layout":{"type":"flex","orientation":"vertical","justifyContent":"stretch","verticalAlignment":"top"}} -->
<div class="wp-block-group has-border-color has-brandy-foreground-border-color has-white-background-color has-background" style="border-width:1px;border-radius:30px;min-height:100%;padding-top:29px;padding-right:29px;padding-bottom:29px;padding-left:29px;box-shadow:var(--wp--preset--shadow--shadow-1)"><!-- wp:group {"displaySettings":{"key":"relative","name":"Relative"},"metadata":{"name":"Course media"},"style":{"spacing":{"blockGap":"0px","padding":{"top":"0","right":"0","bottom":"0","left":"0"}}},"layout":{"type":"default"}} -->
<div class="wp-block-group" style="padding-top:0;padding-right:0;padding-bottom:0;padding-left:0"><!-- wp:image {"width":"100%","height":"160px","scale":"cover","metadata":{"bindings":{"url":{"source":"bookster/service","args":{"key":"image"}},"alt":{"source":"bookster/service","args":{"key":"name"}}}}} -->
<figure class="wp-block-image is-resized"><img alt="" style="object-fit:cover;width:100%;height:160px"/></figure>
<!-- /wp:image -->

<!-- wp:group {"displaySettings":{"key":"absolute","name":"Absolute","width":"","height":"","dimensions":{"top":"10px","right":"10px"}},"metadata":{"name":"Course badge"},"style":{"spacing":{"blockGap":"0px"}},"layout":{"type":"default"}} -->
<div class="wp-block-group"><!-- wp:bookster/badges /--></div>
<!-- /wp:group -->

<!-- wp:group {"displaySettings":{"key":"absolute","name":"Absolute","width":"","height":"","dimensions":{"left":"10px","bottom":"10px"}},"metadata":{"name":"Course category"},"style":{"spacing":{"blockGap":"0px","padding":{"top":"7px","right":"10px","bottom":"7px","left":"10px"}},"border":{"radius":"6px"},"shadow":"var:preset|shadow|shadow-2"},"backgroundColor":"white","layout":{"type":"default"}} -->
<div class="wp-block-group has-white-background-color has-background" style="border-radius:6px;padding-top:7px;padding-right:10px;padding-bottom:7px;padding-left:10px;box-shadow:var(--wp--preset--shadow--shadow-2)"><!-- wp:paragraph {"placeholder":"Service Category","metadata":{"bindings":{"content":{"source":"bookster/service","args":{"key":"category"}}}},"style":{"typography":{"fontSize":"12px","fontWeight":"600","lineHeight":"0.666667","textTransform":"uppercase"},"spacing":{"margin":{"top":"0","bottom":"0"}}},"textColor":"brandy-foreground"} -->
<p class="has-brandy-foreground-color has-text-color" style="margin-top:0;margin-bottom:0;font-size:12px;font-weight:600;line-height:0.666667;text-transform:uppercase"></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group --></div>
<!-- /wp:group -->

<!-- wp:group {"metadata":{"name":"Course body"},"style":{"layout":{"selfStretch":"fill"},"spacing":{"blockGap":"13.35px","padding":{"bottom":"25px"}},"border":{"bottom":{"color":"var:preset|color|brandy-border","width":"1px","style":"dashed"}}},"layout":{"type":"default"}} -->
<div class="wp-block-group" style="border-bottom-color:var(--wp--preset--color--brandy-border);border-bottom-style:dashed;border-bottom-width:1px;padding-bottom:25px"><!-- wp:heading {"level":3,"placeholder":"Service Name","metadata":{"bindings":{"content":{"source":"bookster/service","args":{"key":"name"}}}},"style":{"typography":{"fontSize":"24px","fontWeight":"500","lineHeight":"1.28"},"spacing":{"margin":{"top":"0","bottom":"0"}},"@mobile":{"typography":{"fontSize":"20px"}}}} -->
<h3 class="wp-block-heading" style="margin-top:0;margin-bottom:0;font-size:24px;font-weight:500;line-height:1.28"></h3>
<!-- /wp:heading -->

<!-- wp:paragraph {"placeholder":"Service Description","metadata":{"bindings":{"content":{"source":"bookster/service","args":{"key":"description"}}}},"className":"is-style-bookster-clamp-2","style":{"typography":{"fontSize":"14px"},"spacing":{"margin":{"top":"0","bottom":"0"}}},"textColor":"brandy-muted-foreground"} -->
<p class="is-style-bookster-clamp-2 has-brandy-muted-foreground-color has-text-color" style="margin-top:0;margin-bottom:0;font-size:14px"></p>
<!-- /wp:paragraph -->

<!-- wp:group {"metadata":{"name":"Course meta"},"style":{"spacing":{"blockGap":"10px","margin":{"top":"11.8px"}}},"layout":{"type":"flex","flexWrap":"nowrap","verticalAlignment":"center"}} -->
<div class="wp-block-group" style="margin-top:11.8px"><!-- wp:group {"metadata":{"name":"Meta chip"},"style":{"typography":{"lineHeight":"1"},"spacing":{"blockGap":"6px","padding":{"top":"5px","right":"9px","bottom":"5px","left":"7px"}},"border":{"radius":"100px","width":"1px"}},"borderColor":"brandy-border","layout":{"type":"flex","flexWrap":"nowrap","verticalAlignment":"center"}} -->
<div class="wp-block-group has-border-color has-brandy-border-border-color" style="border-width:1px;border-radius:100px;padding-top:5px;padding-right:9px;padding-bottom:5px;padding-left:7px;line-height:1"><!-- wp:brandy/icon {"iconName":"clock","style":{"typography":{"fontSize":"16px"}},"textColor":"brandy-muted-foreground"} -->
<div class="wp-block-brandy-icon has-brandy-muted-foreground-color has-text-color" style="font-size:16px"> <i class="ph ph-clock"></i></div>
<!-- /wp:brandy/icon -->

<!-- wp:paragraph {"style":{"typography":{"fontSize":"14px","lineHeight":"1.142857"},"spacing":{"margin":{"top":"0","bottom":"0"}}}} -->
<p style="margin-top:0;margin-bottom:0;font-size:14px;line-height:1.142857">4 weeks</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->

<!-- wp:bookster/tags /--></div>
<!-- /wp:group --></div>
<!-- /wp:group -->

<!-- wp:group {"metadata":{"name":"Course footer"},"style":{"spacing":{"blockGap":"30px","margin":{"top":"7.06px"}}},"layout":{"type":"flex","flexWrap":"wrap","verticalAlignment":"center","justifyContent":"space-between"}} -->
<div class="wp-block-group" style="margin-top:7.06px"><!-- wp:paragraph {"placeholder":"Service Price","metadata":{"bindings":{"content":{"source":"bookster/service","args":{"key":"price","format":"compare"}}}},"className":"tutor-course-price","style":{"typography":{"fontSize":"16px","fontWeight":"600","lineHeight":"1.602"},"spacing":{"margin":{"top":"0","bottom":"0"}}}} -->
<p class="tutor-course-price" style="margin-top:0;margin-bottom:0;font-size:16px;font-weight:600;line-height:1.602"></p>
<!-- /wp:paragraph -->

<!-- wp:buttons {"style":{"spacing":{"blockGap":"0px"}},"layout":{"type":"flex"}} -->
<div class="wp-block-buttons"><!-- wp:button {"tagName":"button","className":"bookster-booking-button"} -->
<div class="wp-block-button bookster-booking-button"><button type="button" class="wp-block-button__link wp-element-button">Book Now</button></div>
<!-- /wp:button --></div>
<!-- /wp:buttons --></div>
<!-- /wp:group --></div>
<!-- /wp:group -->
<!-- /wp:bookster/service-template --></div>
<!-- /wp:bookster/service-collection --></div>
<!-- /wp:group -->
