<?php
/**
 * Title: Bookster Clinic V2 CTA Banner
 * Slug: bookster/clinic-v2-cta-banner
 * Categories: bookster, brandy-call-to-action
 * Description: A contained 1440 wide card with a 46px corner on a white to pale blue diagonal gradient crossed by a faint blue hairline grid: the Bookster product lockup, a two line Fredoka headline, a slate sub line and a Bookster blue Download Bookster button on the left, with a flat illustration of the Bookster booking app on the right.
 * Keywords: brandy, bookster, clinic, dental, cta, call to action, banner, card, download, product, app, illustration, booking
 * Viewport Width: 1920
 */

/*
 * Spacing ownership: both `padding.top` and `padding.bottom` are an explicit
 * `0px` rather than an omission - an omitted top would inherit the theme's root
 * padding the moment this pattern became a template's first child. The 100px
 * above this band is the testimonials band's own paddingBottom. The 135px below
 * it is DRAWN as this band's own paddingBottom in Figma, but the hashtag strip
 * below already ships it as a 128.516px paddingTop (the drawn 135 less its own
 * Fredoka cap offset), so writing it here too would double the join to 270.
 * Move it back here only together with removing it from the strip.
 *
 * The band is a 1440 wide card on the content column, not a full bleed one: the
 * root is a transparent constrained group at contentSize 1440px, so the card
 * lands on the design's 240px gutters at 1920 and on the theme's own root
 * padding below 1504. The root carries no left/right padding of its own, which
 * is what keeps `has-global-padding` in charge of the small-screen gutter.
 *
 * The card ground is one `style.color.gradient` value carrying twelve layers:
 * seven vertical and four horizontal hairlines of the design's #0061FE grid,
 * each with the drawn diagonal alpha ramp solved for its own two endpoints, over
 * the #FFFFFF -> #DAE8FF base gradient. The grid frame starts 624.52px in from
 * the card's left edge, so every horizontal layer is right aligned at 100%.
 * Figma stacks two rectangles here - a white base with a 1px #D3C8EC stroke and
 * the gradient with a 2px inside #0061FE stroke at 20% - but the rendered ring
 * is only the blue: sampled at the reference PNG's left edge it is
 * rgb(204,223,255) and at the right edge rgb(178,207,255), which is exactly
 * rgba(0,97,254,0.2) composited over the card's own gradient at each end. One
 * 2px #0061FE33 border over a border-box background reproduces both.
 *
 * The button deviates from `styles.elements.button` on purpose: it is an
 * instance of Bookster's shared "Button / Large" marketing component in the
 * product's own blue, not SmileClinic's language, which is why P1 excluded it
 * from the profile. Only the deviating properties are inline - background,
 * hover background, the 30/17 padding and the 20px line box that make the drawn
 * 201x54. Radius, size, weight, transform and shadow still come from the theme.
 * The explicit background would otherwise pin the button through the theme's
 * :hover rule, so the hover is restated as a native `:hover` state.
 *
 * The card's min-height is the drawn 545px capped by the card's own drawn
 * proportion, `min(545px, (100vw - 64px) * 0.378472)`: a flat 545 holds at 1920
 * but leaves 63px of dead ground under the content at 1024, where the copy stops
 * scaling at its clamp floor. Written this way the card measures 545.00 at 1920
 * and shrinks with the artwork below it.
 *
 * Type scales through a container query on the copy column, because the theme's
 * @tablet band stops at 1023 and 1024 needs one. The column and the illustration
 * stack at @tablet and @mobile through the native child-layout viewport keys;
 * the drawn 98/62 card gutters are the only spacing relaxed there, since a 98px
 * gutter leaves 162px of content at 390.
 */
?>

<!-- wp:group {"metadata":{"name":"Bookster Clinic V2 CTA Banner","categories":["bookster","brandy-call-to-action"],"patternName":"bookster/clinic-v2-cta-banner"},"align":"full","style":{"spacing":{"blockGap":"0px","padding":{"top":"0px","bottom":"0px"}}},"layout":{"type":"constrained","contentSize":"1440px"}} -->
<div class="wp-block-group alignfull" style="padding-top:0px;padding-bottom:0px"><!-- wp:group {"metadata":{"name":"CTA Card"},"style":{"color":{"gradient":"linear-gradient(180deg,rgba(0,97,254,0.0270) 0%,rgba(0,97,254,0.0013) 100%) 43.3812% 0/1px 100% no-repeat,linear-gradient(180deg,rgba(0,97,254,0.0350) 0%,rgba(0,97,254,0.0092) 100%) 51.5636% 0/1px 100% no-repeat,linear-gradient(180deg,rgba(0,97,254,0.0429) 0%,rgba(0,97,254,0.0172) 100%) 59.7460% 0/1px 100% no-repeat,linear-gradient(180deg,rgba(0,97,254,0.0509) 0%,rgba(0,97,254,0.0252) 100%) 67.9285% 0/1px 100% no-repeat,linear-gradient(180deg,rgba(0,97,254,0.0589) 0%,rgba(0,97,254,0.0331) 100%) 76.1112% 0/1px 100% no-repeat,linear-gradient(180deg,rgba(0,97,254,0.0668) 0%,rgba(0,97,254,0.0411) 100%) 84.2936% 0/1px 100% no-repeat,linear-gradient(180deg,rgba(0,97,254,0.0748) 0%,rgba(0,97,254,0.0491) 100%) 92.4760% 0/1px 100% no-repeat,linear-gradient(90deg,rgba(0,97,254,0.0219) 0%,rgba(0,97,254,0.0771) 100%) 100% 19.7739%/56.6491% 1px no-repeat,linear-gradient(90deg,rgba(0,97,254,0.0163) 0%,rgba(0,97,254,0.0716) 100%) 100% 41.4945%/56.6491% 1px no-repeat,linear-gradient(90deg,rgba(0,97,254,0.0108) 0%,rgba(0,97,254,0.0660) 100%) 100% 63.2151%/56.6491% 1px no-repeat,linear-gradient(90deg,rgba(0,97,254,0.0052) 0%,rgba(0,97,254,0.0604) 100%) 100% 84.9360%/56.6491% 1px no-repeat,linear-gradient(59.110deg,#FFFFFF 29.95%,#DAE8FF 100.00%)"},"border":{"radius":"46px","width":"2px","style":"solid","color":"#0061FE33"},"dimensions":{"minHeight":"min(545px, (100vw - 64px) * 0.378472)"},"spacing":{"blockGap":"0px","padding":{"top":"82px","right":"61.75px","bottom":"71.5px","left":"98px"}},"@tablet":{"spacing":{"blockGap":"40px","padding":{"top":"56px","right":"48px","bottom":"56px","left":"48px"}}},"@mobile":{"spacing":{"blockGap":"32px","padding":{"top":"40px","right":"24px","bottom":"40px","left":"24px"}}}},"layout":{"type":"flex","flexWrap":"wrap","justifyContent":"space-between","verticalAlignment":"top"}} -->
<div class="wp-block-group has-border-color has-background" style="border-color:#0061FE33;border-style:solid;border-width:2px;border-radius:46px;background:linear-gradient(180deg,rgba(0,97,254,0.0270) 0%,rgba(0,97,254,0.0013) 100%) 43.3812% 0/1px 100% no-repeat,linear-gradient(180deg,rgba(0,97,254,0.0350) 0%,rgba(0,97,254,0.0092) 100%) 51.5636% 0/1px 100% no-repeat,linear-gradient(180deg,rgba(0,97,254,0.0429) 0%,rgba(0,97,254,0.0172) 100%) 59.7460% 0/1px 100% no-repeat,linear-gradient(180deg,rgba(0,97,254,0.0509) 0%,rgba(0,97,254,0.0252) 100%) 67.9285% 0/1px 100% no-repeat,linear-gradient(180deg,rgba(0,97,254,0.0589) 0%,rgba(0,97,254,0.0331) 100%) 76.1112% 0/1px 100% no-repeat,linear-gradient(180deg,rgba(0,97,254,0.0668) 0%,rgba(0,97,254,0.0411) 100%) 84.2936% 0/1px 100% no-repeat,linear-gradient(180deg,rgba(0,97,254,0.0748) 0%,rgba(0,97,254,0.0491) 100%) 92.4760% 0/1px 100% no-repeat,linear-gradient(90deg,rgba(0,97,254,0.0219) 0%,rgba(0,97,254,0.0771) 100%) 100% 19.7739%/56.6491% 1px no-repeat,linear-gradient(90deg,rgba(0,97,254,0.0163) 0%,rgba(0,97,254,0.0716) 100%) 100% 41.4945%/56.6491% 1px no-repeat,linear-gradient(90deg,rgba(0,97,254,0.0108) 0%,rgba(0,97,254,0.0660) 100%) 100% 63.2151%/56.6491% 1px no-repeat,linear-gradient(90deg,rgba(0,97,254,0.0052) 0%,rgba(0,97,254,0.0604) 100%) 100% 84.9360%/56.6491% 1px no-repeat,linear-gradient(59.110deg,#FFFFFF 29.95%,#DAE8FF 100.00%);min-height:min(545px, (100vw - 64px) * 0.378472);padding-top:82px;padding-right:61.75px;padding-bottom:71.5px;padding-left:98px"><!-- wp:group {"metadata":{"name":"CTA Copy"},"style":{"layout":{"selfStretch":"fixed","flexSize":"48.19178%"},"spacing":{"blockGap":"0px"},"css":"\u0026{container-type:inline-size}","@tablet":{"layout":{"selfStretch":"fixed","flexSize":"100%"}},"@mobile":{"layout":{"selfStretch":"fixed","flexSize":"100%"}}},"layout":{"type":"default"}} -->
<div class="wp-block-group has-custom-css"><!-- wp:image {"width":"clamp(100px,25.691057cqw,158px)","sizeSlug":"full","linkDestination":"none","metadata":{"name":"Bookster product lockup"},"style":{"spacing":{"margin":{"top":"0","bottom":"0"}}}} -->
<figure class="wp-block-image size-full is-resized" style="margin-top:0;margin-bottom:0"><img src="https://demo.wpbookster.com/wp-content/uploads/bookster-assets/templates/clinic/cta-banner-bookster-logo-lockup.webp" alt="Bookster" style="width:clamp(100px,25.691057cqw,158px);height:auto"/></figure>
<!-- /wp:image -->

<!-- wp:heading {"metadata":{"name":"CTA headline"},"style":{"typography":{"fontSize":"clamp(28px,9.756098cqw,60px)","fontWeight":"500","lineHeight":"1.1666667"},"spacing":{"margin":{"top":"24.34px","bottom":"0"}}},"textColor":"brandy-foreground"} -->
<h2 class="wp-block-heading has-brandy-foreground-color has-text-color" style="margin-top:24.34px;margin-bottom:0;font-size:clamp(28px,9.756098cqw,60px);font-weight:500;line-height:1.1666667">Find out if Bookster is right for you!</h2>
<!-- /wp:heading -->

<!-- wp:paragraph {"metadata":{"name":"CTA sub line"},"style":{"color":{"text":"#5A6D80"},"typography":{"fontSize":"clamp(16px,3.252033cqw,20px)","fontWeight":"400","lineHeight":"1.5"},"spacing":{"margin":{"top":"19.42px","bottom":"0"}}}} -->
<p class="has-text-color" style="color:#5A6D80;margin-top:19.42px;margin-bottom:0;font-size:clamp(16px,3.252033cqw,20px);font-weight:400;line-height:1.5">Install Bookster to simplify booking, manage appointments, and let customers schedule anytime, anywhere.</p>
<!-- /wp:paragraph -->

<!-- wp:buttons {"metadata":{"name":"CTA action"},"style":{"spacing":{"margin":{"top":"42.24px","bottom":"0"}}},"layout":{"type":"flex","justifyContent":"left"}} -->
<div class="wp-block-buttons" style="margin-top:42.24px;margin-bottom:0"><!-- wp:button {"metadata":{"name":"Bookster product link"},"style":{"color":{"background":"#0061FE"},":hover":{"color":{"background":"#0057E5"}},"spacing":{"padding":{"top":"17px","right":"30px","bottom":"17px","left":"30px"}},"typography":{"lineHeight":"1.25"}},"url":"https://wpbookster.com","linkTarget":"_blank","rel":"noreferrer noopener"} -->
<div class="wp-block-button"><a class="wp-block-button__link has-background wp-element-button" href="https://wpbookster.com" style="background-color:#0061FE;padding-top:17px;padding-right:30px;padding-bottom:17px;padding-left:30px;line-height:1.25" target="_blank" rel="noreferrer noopener">Download Bookster</a></div>
<!-- /wp:button -->

<!-- wp:button {"metadata":{"name":"Bookster demo link"},"style":{"color":{"text":"#0061FE","background":"#0061FE00"},":hover":{"color":{"background":"#0061FE","text":"#FFFFFF"}},"border":{"color":"#0061FE","width":"1.5px","style":"solid"},"spacing":{"padding":{"top":"15.5px","right":"28.5px","bottom":"15.5px","left":"28.5px"}},"typography":{"lineHeight":"1.25"}},"url":"https://demo.wpbookster.com","linkTarget":"_blank","rel":"noreferrer noopener"} -->
<div class="wp-block-button"><a class="wp-block-button__link has-text-color has-background has-border-color wp-element-button" href="https://demo.wpbookster.com" style="border-color:#0061FE;border-style:solid;border-width:1.5px;color:#0061FE;background-color:#0061FE00;padding-top:15.5px;padding-right:28.5px;padding-bottom:15.5px;padding-left:28.5px;line-height:1.25" target="_blank" rel="noreferrer noopener">Book a Demo</a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons --></div>
<!-- /wp:group -->

<!-- wp:image {"sizeSlug":"full","linkDestination":"none","metadata":{"name":"Bookster app illustration"},"style":{"layout":{"selfStretch":"fixed","flexSize":"45.83751%"},"spacing":{"margin":{"top":"9.5px","bottom":"0"}},"@tablet":{"layout":{"selfStretch":"fixed","flexSize":"100%"},"spacing":{"margin":{"top":"0","bottom":"0"}}},"@mobile":{"layout":{"selfStretch":"fixed","flexSize":"100%"},"spacing":{"margin":{"top":"0","bottom":"0"}}}}} -->
<figure class="wp-block-image size-full" style="margin-top:9.5px;margin-bottom:0"><img src="https://demo.wpbookster.com/wp-content/uploads/bookster-assets/templates/clinic/cta-banner-bookster-app-illustration.webp" alt="The Bookster app: a month calendar of booked slots, an appointment time picker, a dental treatment card and a patient vitals card"/></figure>
<!-- /wp:image --></div>
<!-- /wp:group --></div>
<!-- /wp:group -->
