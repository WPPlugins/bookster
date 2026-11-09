<?php
/**
 * Title: Bookster Sport Popular Activities
 * Slug: bookster/sport-popular-activities
 * Categories: bookster, services
 * Description: A centred display heading over a category chip filter row and a three by two grid of tall photo cards, each card a full bleed action photograph under a soft scrim with a white info panel inset at its foot holding a pale tag chip, the venue and locality on the left and the price and duration on the right.
 * Keywords: brandy, bookster, sport, activities, venues, filter, chips, cards, photo cards, grid, service collection, booking, playvora
 * Viewport Width: 1920
 *
 * LIVE BOOKING DATA. Every card is one row of the Bookster services table,
 * rendered through `bookster/service-collection`; nothing in this file names a
 * venue, a price or a photograph. Copy, prices, durations and cover images all
 * come from `sections.services` in `../site.json`, imported by the Setup Wizard.
 *
 * The chips are `bookster/service-collection-filter`, which prints one pill per
 * service CATEGORY with a listed service and refetches the grid through the
 * Interactivity router. Figma draws six chips; the data fills fewer categories.
 *
 * The pale chip on each card is the service's TAG (`bookster/tags`), not its
 * category - the design shows the sport (Football, Volleyball) on a card that
 * belongs to the Team Sports group. A service with no tags renders the card
 * without its chip.
 *
 * The active chip's #CCFB55 fill is visible:false in Figma: the drawn active
 * state is transparent with a near-black stroke, never lime. The card's hidden
 * lime btn_sport CTA stays out too; the service name is the card's booking
 * button instead (a Text-style Booking Button in the h3).
 *
 * Three things the drawn card asks for that Bookster has no field to answer,
 * all absent by design rather than oversight: the duration's leading slash is a
 * separate paragraph because the bound duration renders "1 hour" on its own; the price follows the store's "number of decimals" setting
 * ("$350.00" at the default 2, against the drawn "$350"); and the locality is
 * the service DESCRIPTION, which is the only free text field a service has.
 */
?>
<!-- wp:group {"metadata":{"name":"Popular Activities","categories":["bookster","services"],"patternName":"bookster/sport-popular-activities"},"align":"full","style":{"spacing":{"padding":{"top":"137.6px","bottom":"0px"},"blockGap":"50px"}},"layout":{"type":"constrained","contentSize":"1440px"},"anchor":"popular-activities"} -->
<div class="wp-block-group alignfull" id="popular-activities" style="padding-top:137.6px;padding-bottom:0px">
<!-- wp:group {"metadata":{"name":"Head"},"style":{"spacing":{"blockGap":"35px"}},"layout":{"type":"default"}} -->
<div class="wp-block-group">
<!-- wp:heading {"style":{"typography":{"fontSize":"48px","fontWeight":"600","lineHeight":"1.2083333","textAlign":"center"},"@tablet":{"typography":{"fontSize":"40px"}},"@mobile":{"typography":{"fontSize":"32px"}}},"textColor":"brandy-foreground"} -->
<h2 class="wp-block-heading has-text-align-center has-brandy-foreground-color has-text-color" style="font-size:48px;font-weight:600;line-height:1.2083333">Popular Activities</h2>
<!-- /wp:heading -->

<!-- wp:bookster/service-collection-filter {"queryId":"activities-1","style":{"css":"& .bookster-service-collection-filter__list{justify-content:center}& .bookster-service-collection-filter__item{background-color:var(\u002d\u002dwp\u002d\u002dpreset\u002d\u002dcolor\u002d\u002dwhite)!important;border:1.5px solid var(\u002d\u002dwp\u002d\u002dpreset\u002d\u002dcolor\u002d\u002dbrandy-border)!important;line-height:11px!important;padding:15px 19px!important}& .bookster-service-collection-filter__item.is-active{background-color:transparent!important;border-color:var(\u002d\u002dwp\u002d\u002dpreset\u002d\u002dcolor\u002d\u002dbrandy-foreground)!important}"}} /-->
</div>
<!-- /wp:group -->

<!-- wp:bookster/service-collection {"queryId":"activities-1","displayLayout":{"layout":"grid","columns":3},"perPage":6,"style":{"css":"& .wp-block-bookster-service-template{grid-gap:30px!important;grid-template-columns:repeat(auto-fill,minmax(max(320px,33.33333% - 20px),1fr))!important}& .wp-block-bookster-service-template > li{display:flex}& .wp-block-image img{aspect-ratio:460/600}& .bookster-record-list{gap:6px}& .bookster-record-list__item{background-color:var(\u002d\u002dwp\u002d\u002dpreset\u002d\u002dcolor\u002d\u002dbrandy-secondary)!important;border:0!important;border-radius:6px!important;color:var(\u002d\u002dwp\u002d\u002dpreset\u002d\u002dcolor\u002d\u002dbrandy-foreground);font-size:10px;font-weight:600;letter-spacing:0.1px;line-height:7px!important;padding:8px 10px!important;text-transform:uppercase}& .sport-venue-line{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}& .bookster-booking-button__heading{color:var(--wp--preset--color--brandy-foreground);font-size:16px;font-weight:500;line-height:19px}"}} -->
<div class="wp-block-bookster-service-collection has-custom-css"><!-- wp:bookster/service-template -->
<!-- wp:group {"displaySettings":{"key":"relative","name":"Relative"},"metadata":{"name":"Activity card"},"style":{"border":{"radius":"20px"},"spacing":{"blockGap":"0px","padding":{"top":"0px","right":"0px","bottom":"0px","left":"0px"}},"layout":{"selfStretch":"fill"}},"layout":{"type":"default"}} -->
<div class="wp-block-group" style="border-radius:20px;padding-top:0px;padding-right:0px;padding-bottom:0px;padding-left:0px"><!-- wp:image {"width":"100%","scale":"cover","metadata":{"bindings":{"url":{"source":"bookster/service","args":{"key":"image"}},"alt":{"source":"bookster/service","args":{"key":"name"}}}},"style":{"border":{"radius":"20px"}}} -->
<figure class="wp-block-image is-resized has-custom-border"><img alt="" style="border-radius:20px;object-fit:cover;width:100%;height:auto"/></figure>
<!-- /wp:image -->

<!-- wp:group {"displaySettings":{"key":"absolute","name":"Absolute","dimensions":{"top":"0px","right":"0px","bottom":"0px","left":"0px"}},"metadata":{"name":"Card scrim"},"style":{"border":{"radius":"20px"},"spacing":{"padding":{"top":"0px","right":"0px","bottom":"0px","left":"0px"}}},"gradient":"gradient-1","layout":{"type":"default"}} -->
<div class="wp-block-group has-gradient-1-gradient-background has-background" style="border-radius:20px;padding-top:0px;padding-right:0px;padding-bottom:0px;padding-left:0px"></div>
<!-- /wp:group -->

<!-- wp:group {"displaySettings":{"key":"absolute","name":"Absolute","dimensions":{"bottom":"20px","left":"20px","right":"20px"}},"metadata":{"name":"Card panel"},"style":{"border":{"radius":"16px"},"shadow":"var:preset|shadow|shadow-3","spacing":{"padding":{"top":"20px","right":"20px","bottom":"20px","left":"20px"},"blockGap":"12px"}},"backgroundColor":"white","layout":{"type":"default"}} -->
<div class="wp-block-group has-white-background-color has-background" style="border-radius:16px;padding-top:20px;padding-right:20px;padding-bottom:20px;padding-left:20px;box-shadow:var(--wp--preset--shadow--shadow-3)"><!-- wp:bookster/tags /-->

<!-- wp:group {"metadata":{"name":"Card meta"},"style":{"spacing":{"blockGap":{"top":"0px","left":"20px"}}},"layout":{"type":"flex","flexWrap":"nowrap","verticalAlignment":"center"}} -->
<div class="wp-block-group"><!-- wp:group {"metadata":{"name":"Venue"},"style":{"spacing":{"blockGap":"7.6px"},"dimensions":{"minWidth":"0px"},"layout":{"selfStretch":"fill"}},"layout":{"type":"default"}} -->
<div class="wp-block-group" style="min-width:0px"><!-- wp:bookster/booking-button {"text":"Service Name","className":"is-style-text","headingLevel":3,"metadata":{"bindings":{"text":{"source":"bookster/service","args":{"key":"book_label","format":"name"}}}}} --><div class="wp-block-buttons"><div class="wp-block-bookster-booking-button wp-block-button is-style-text" data-button-props="{&quot;className&quot;:&quot;bookster-booking-button__text&quot;,&quot;style&quot;:{},&quot;children&quot;:&quot;Service Name&quot;}" data-heading-level="3"><h3 class="bookster-booking-button__heading"><button type="button" class="bookster-booking-button__text">Service Name</button></h3></div></div><!-- /wp:bookster/booking-button -->

<!-- wp:paragraph {"placeholder":"Service Description","metadata":{"bindings":{"content":{"source":"bookster/service","args":{"key":"description"}}}},"className":"sport-venue-line","style":{"typography":{"fontSize":"14px","fontWeight":"400","lineHeight":"18px"},"spacing":{"margin":{"top":"0","bottom":"0"}}},"textColor":"brandy-muted-foreground"} -->
<p class="sport-venue-line has-brandy-muted-foreground-color has-text-color" style="margin-top:0;margin-bottom:0;font-size:14px;font-weight:400;line-height:18px"></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->

<!-- wp:group {"metadata":{"name":"Price"},"style":{"spacing":{"blockGap":"11px"},"layout":{"selfStretch":"fixedNoShrink","flexSize":"auto"}},"layout":{"type":"default"}} -->
<div class="wp-block-group"><!-- wp:paragraph {"placeholder":"Service Price","metadata":{"bindings":{"content":{"source":"bookster/service","args":{"key":"price","format":"currency"}}}},"style":{"typography":{"fontSize":"16px","fontWeight":"600","lineHeight":"19px","textAlign":"center"},"spacing":{"margin":{"top":"0","bottom":"0"}}},"textColor":"brandy-foreground"} -->
<p class="has-text-align-center has-brandy-foreground-color has-text-color" style="margin-top:0;margin-bottom:0;font-size:16px;font-weight:600;line-height:19px"></p>
<!-- /wp:paragraph -->

<!-- wp:group {"metadata":{"name":"Duration"},"style":{"spacing":{"blockGap":"0px"},"typography":{"fontSize":"12px","fontWeight":"400","lineHeight":"15px"}},"textColor":"brandy-muted-foreground","layout":{"type":"flex","flexWrap":"nowrap","justifyContent":"center","verticalAlignment":"center"}} -->
<div class="wp-block-group has-brandy-muted-foreground-color has-text-color" style="font-size:12px;font-weight:400;line-height:15px"><!-- wp:paragraph {"style":{"spacing":{"margin":{"top":"0","bottom":"0"}}}} -->
<p style="margin-top:0;margin-bottom:0">/</p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"placeholder":"Service Duration","metadata":{"bindings":{"content":{"source":"bookster/service","args":{"key":"duration","format":"auto"}}}},"style":{"spacing":{"margin":{"top":"0","bottom":"0"}}}} -->
<p style="margin-top:0;margin-bottom:0"></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group --></div>
<!-- /wp:group --></div>
<!-- /wp:group --></div>
<!-- /wp:group --></div>
<!-- /wp:group -->

<!-- /wp:bookster/service-template --></div>
<!-- /wp:bookster/service-collection --></div>
<!-- /wp:group -->
