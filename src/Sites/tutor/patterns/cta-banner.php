<?php
/**
 * Title: Bookster Tutor CTA Banner
 * Slug: bookster/tutor-cta-banner
 * Categories: bookster, brandy-call-to-action
 * Description: A contained rounded card on a pale blue diagonal gradient behind a faint blue line grid: the Bookster product lockup, a three line Lora display headline and a pink Download Now link to the Bookster site on the left, with a large flat illustration of the Bookster booking app on the right.
 * Keywords: brandy, bookster, tutor, cta, call to action, banner, card, download, product, app, illustration, booking
 * Viewport Width: 1920
 */

/*
 * The band is a 1440 wide card sitting on the content column, not a full bleed
 * one: the root is a transparent constrained group at contentSize 1440px, so the
 * card lands on the design's 240px gutters at 1920 and on the theme's own root
 * padding below 1504.
 *
 * The card's ground is one `style.color.gradient` value carrying twelve layers:
 * seven vertical and four horizontal hairlines of the design's #0061FE grid,
 * each with the drawn diagonal alpha ramp baked into its own two stops, over the
 * #FAFDFF -> #DAE8FF base gradient. The grid frame starts 624.52px in from the
 * card's left edge and is clipped by the card's own 46px radius, which is why
 * every horizontal layer is right aligned at `100%`.
 *
 * The illustration carries a 16px bottom margin because its drop shadow bleeds
 * 17.6px ABOVE the artwork: the exported box is vertically centred 8px lower
 * than the drawn one, and the margin moves the centring back onto the drawn top
 * edge at y=33 without any positioning.
 *
 * Type scales through a container query on the copy column (the theme's @tablet
 * band stops at 1023, so 1024 needs one). The column stacks at @tablet and
 * @mobile through the native child-layout viewport keys.
 */
?>

<!-- wp:group {"metadata":{"name":"Bookster Tutor CTA Banner","categories":["bookster","brandy-call-to-action"],"patternName":"bookster/tutor-cta-banner"},"align":"full","style":{"typography":{"lineHeight":"0"},"spacing":{"blockGap":"0px","padding":{"top":"135px","bottom":"0px"}}},"layout":{"type":"constrained","contentSize":"1440px"}} -->
<div class="wp-block-group alignfull" style="padding-top:135px;padding-bottom:0px;line-height:0"><!-- wp:group {"metadata":{"name":"CTA Card"},"style":{"color":{"gradient":"linear-gradient(180deg,rgba(0,97,254,0.0271) 0%,rgba(0,97,254,0.0012) 100%) 43.3996% 0/1px 100% no-repeat,linear-gradient(180deg,rgba(0,97,254,0.0351) 0%,rgba(0,97,254,0.0091) 100%) 51.5594% 0/1px 100% no-repeat,linear-gradient(180deg,rgba(0,97,254,0.0430) 0%,rgba(0,97,254,0.0171) 100%) 59.7192% 0/1px 100% no-repeat,linear-gradient(180deg,rgba(0,97,254,0.0510) 0%,rgba(0,97,254,0.0251) 100%) 67.8784% 0/1px 100% no-repeat,linear-gradient(180deg,rgba(0,97,254,0.0590) 0%,rgba(0,97,254,0.0331) 100%) 76.0389% 0/1px 100% no-repeat,linear-gradient(180deg,rgba(0,97,254,0.0669) 0%,rgba(0,97,254,0.0410) 100%) 84.1981% 0/1px 100% no-repeat,linear-gradient(180deg,rgba(0,97,254,0.0749) 0%,rgba(0,97,254,0.0490) 100%) 92.3579% 0/1px 100% no-repeat,linear-gradient(90deg,rgba(0,97,254,0.0219) 0%,rgba(0,97,254,0.0773) 100%) 100% 19.9963%/56.6306% 1px no-repeat,linear-gradient(90deg,rgba(0,97,254,0.0163) 0%,rgba(0,97,254,0.0717) 100%) 100% 41.5570%/56.6306% 1px no-repeat,linear-gradient(90deg,rgba(0,97,254,0.0108) 0%,rgba(0,97,254,0.0661) 100%) 100% 63.1176%/56.6306% 1px no-repeat,linear-gradient(90deg,rgba(0,97,254,0.0052) 0%,rgba(0,97,254,0.0605) 100%) 100% 84.6783%/56.6306% 1px no-repeat,linear-gradient(59.110deg,#FAFDFF 29.95%,#DAE8FF 100.00%)"},"border":{"radius":"46px","width":"1px","style":"solid","color":"#D3C8EC"},"dimensions":{"minHeight":"545px"},"spacing":{"blockGap":"40px","padding":{"top":"0px","right":"68px","bottom":"0px","left":"99px"}},"@tablet":{"spacing":{"padding":{"top":"48px","right":"48px","bottom":"48px","left":"48px"}}},"@mobile":{"spacing":{"padding":{"top":"40px","right":"24px","bottom":"40px","left":"24px"}}}},"layout":{"type":"flex","flexWrap":"wrap","justifyContent":"space-between","verticalAlignment":"center"}} -->
<div class="wp-block-group has-border-color has-background" style="border-color:#D3C8EC;border-style:solid;border-width:1px;border-radius:46px;background:linear-gradient(180deg,rgba(0,97,254,0.0271) 0%,rgba(0,97,254,0.0012) 100%) 43.3996% 0/1px 100% no-repeat,linear-gradient(180deg,rgba(0,97,254,0.0351) 0%,rgba(0,97,254,0.0091) 100%) 51.5594% 0/1px 100% no-repeat,linear-gradient(180deg,rgba(0,97,254,0.0430) 0%,rgba(0,97,254,0.0171) 100%) 59.7192% 0/1px 100% no-repeat,linear-gradient(180deg,rgba(0,97,254,0.0510) 0%,rgba(0,97,254,0.0251) 100%) 67.8784% 0/1px 100% no-repeat,linear-gradient(180deg,rgba(0,97,254,0.0590) 0%,rgba(0,97,254,0.0331) 100%) 76.0389% 0/1px 100% no-repeat,linear-gradient(180deg,rgba(0,97,254,0.0669) 0%,rgba(0,97,254,0.0410) 100%) 84.1981% 0/1px 100% no-repeat,linear-gradient(180deg,rgba(0,97,254,0.0749) 0%,rgba(0,97,254,0.0490) 100%) 92.3579% 0/1px 100% no-repeat,linear-gradient(90deg,rgba(0,97,254,0.0219) 0%,rgba(0,97,254,0.0773) 100%) 100% 19.9963%/56.6306% 1px no-repeat,linear-gradient(90deg,rgba(0,97,254,0.0163) 0%,rgba(0,97,254,0.0717) 100%) 100% 41.5570%/56.6306% 1px no-repeat,linear-gradient(90deg,rgba(0,97,254,0.0108) 0%,rgba(0,97,254,0.0661) 100%) 100% 63.1176%/56.6306% 1px no-repeat,linear-gradient(90deg,rgba(0,97,254,0.0052) 0%,rgba(0,97,254,0.0605) 100%) 100% 84.6783%/56.6306% 1px no-repeat,linear-gradient(59.110deg,#FAFDFF 29.95%,#DAE8FF 100.00%);min-height:545px;padding-top:0px;padding-right:68px;padding-bottom:0px;padding-left:99px"><!-- wp:group {"metadata":{"name":"CTA Copy"},"style":{"layout":{"selfStretch":"fixed","flexSize":"48.38709%"},"spacing":{"blockGap":"0px"},"css":"\u0026{container-type:inline-size}","@tablet":{"layout":{"selfStretch":"fixed","flexSize":"100%"}},"@mobile":{"layout":{"selfStretch":"fixed","flexSize":"100%"}}},"layout":{"type":"default"}} -->
<div class="wp-block-group has-custom-css"><!-- wp:image {"width":"clamp(120px,25.691057cqw,158px)","sizeSlug":"full","linkDestination":"none","metadata":{"name":"Bookster product lockup"},"style":{"spacing":{"margin":{"top":"0","bottom":"0"}}}} -->
<figure class="wp-block-image size-full is-resized" style="margin-top:0;margin-bottom:0"><img src="https://demo.wpbookster.com/wp-content/uploads/bookster-assets/templates/tutor/cta-banner-product-logo-bookster.webp" alt="Bookster" style="width:clamp(120px,25.691057cqw,158px);height:auto"/></figure>
<!-- /wp:image -->

<!-- wp:heading {"metadata":{"name":"CTA headline"},"style":{"typography":{"fontSize":"clamp(28px,9.756098cqw,60px)","fontWeight":"500","lineHeight":"1.233333"},"spacing":{"margin":{"top":"clamp(12px,3.739837cqw,23px)","bottom":"0"}}}} -->
<h2 class="wp-block-heading" style="margin-top:clamp(12px,3.739837cqw,23px);margin-bottom:0;font-size:clamp(28px,9.756098cqw,60px);font-weight:500;line-height:1.233333">Ready to Simplify Appointment Booking?</h2>
<!-- /wp:heading -->

<!-- wp:buttons {"metadata":{"name":"CTA actions"},"style":{"spacing":{"margin":{"top":"clamp(20px,5.691057cqw,35px)","bottom":"0"}}},"layout":{"type":"flex","justifyContent":"left"}} -->
<div class="wp-block-buttons" style="margin-top:clamp(20px,5.691057cqw,35px);margin-bottom:0"><!-- wp:button {"metadata":{"name":"Bookster product link"},"style":{"border":{"radius":"12px"},"spacing":{"padding":{"top":"17px","bottom":"17px","left":"31.7px","right":"31.7px"}},"typography":{"fontWeight":"600"}},"url":"https://wpbookster.com","linkTarget":"_blank","rel":"noreferrer noopener"} -->
<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="https://wpbookster.com" style="border-radius:12px;padding-top:17px;padding-right:31.7px;padding-bottom:17px;padding-left:31.7px;font-weight:600" target="_blank" rel="noreferrer noopener">Download Now</a></div>
<!-- /wp:button -->

<!-- wp:button {"metadata":{"name":"Bookster demo link"},"style":{"color":{"text":"#DB6398","background":"#DB639800"},":hover":{"color":{"background":"#DB6398","text":"#FFFFFF"}},"border":{"color":"#DB6398","radius":"12px","width":"1.5px","style":"solid"},"spacing":{"padding":{"top":"15.5px","bottom":"15.5px","left":"30.2px","right":"30.2px"}},"typography":{"fontWeight":"600"}},"url":"https://demo.wpbookster.com","linkTarget":"_blank","rel":"noreferrer noopener"} -->
<div class="wp-block-button"><a class="wp-block-button__link has-text-color has-background has-border-color wp-element-button" href="https://demo.wpbookster.com" style="border-color:#DB6398;border-radius:12px;border-style:solid;border-width:1.5px;color:#DB6398;background-color:#DB639800;padding-top:15.5px;padding-right:30.2px;padding-bottom:15.5px;padding-left:30.2px;font-weight:600" target="_blank" rel="noreferrer noopener">Book a Demo</a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons --></div>
<!-- /wp:group -->

<!-- wp:image {"sizeSlug":"full","linkDestination":"none","metadata":{"name":"Bookster app illustration"},"style":{"layout":{"selfStretch":"fixed","flexSize":"39.88985%"},"spacing":{"margin":{"top":"0","bottom":"16px"}},"@tablet":{"layout":{"selfStretch":"fixed","flexSize":"100%"}},"@mobile":{"layout":{"selfStretch":"fixed","flexSize":"100%"}}}} -->
<figure class="wp-block-image size-full" style="margin-top:0;margin-bottom:16px"><img src="https://demo.wpbookster.com/wp-content/uploads/bookster-assets/templates/tutor/cta-banner-bookster-app-illustration.webp" alt="The Bookster app: a booking form with name and phone fields, a calendar day picker, a map of nearby locations and a woman booking a lesson on her laptop"/></figure>
<!-- /wp:image --></div>
<!-- /wp:group --></div>
<!-- /wp:group -->
