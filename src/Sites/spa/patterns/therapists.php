<?php
/**
 * Title: Bookster Spa Therapists
 * Slug: bookster/spa-therapists
 * Categories: bookster, team
 * Description: A team band on the page ground: a centred two line display heading over a row of tall portrait cards in a real Embla slider, closed by the slider's own progress rail.
 * Keywords: brandy, bookster, spa, team, therapists, staff, people, portraits, roster, slider, carousel, progress rail
 * Viewport Width: 1920
 *
 * The rail is NOT decoration. It is the slider's own `progressbar` dots
 * variant, so it fills as the row scrolls, and `brandy/slider` deletes its
 * whole control cluster (inline `display:none`, once, at load) on any slider
 * whose snap list has a single entry. Four therapists at the drawn 338px
 * exactly fill the 1440 column, which leaves nothing to scroll and would kill
 * the rail outright, so the slider's viewport is held 90px short of the column
 * with `padding-right` and the row overhangs it by 92px. That 92px is the
 * travel: the fourth card is cut at the viewport edge, faded by the block's
 * own `fadeEdges` mask so the cut reads as a carousel rather than a clip, and
 * it slides fully into view. Below 1024 the tablet and mobile slide counts
 * give the row real travel on their own, so the padding is switched off there.
 *
 * `slidesPerView.desktop` is 3.75 because that is the value at which the slide
 * width formula returns the drawn 338px exactly inside the 1350px viewport
 * ((1350 - 30 * 2.75) / 3.75). Keep the two in step if either changes.
 *
 * Height, corner and colours all reach the rail natively: `controlsDotsColors`
 * carries the two palette slugs, and the two `--embla-progressbar-*`
 * properties are the hooks the theme's own renderer reads. `--embla-shadow-room`
 * is zeroed because Embla's +/-20px viewport bleed overflows the page at 390,
 * where the theme's root inset is only 5vw.
 */
?>

<!-- wp:group {"metadata":{"name":"Brandy Spa Therapists","categories":["bookster","team"],"patternName":"bookster/spa-therapists"},"align":"full","style":{"spacing":{"padding":{"top":"133.208px","bottom":"0px"},"blockGap":"45px"}},"layout":{"type":"constrained","contentSize":"1440px"},"anchor":"therapists"} -->
<div class="wp-block-group alignfull" id="therapists" style="padding-top:133.208px;padding-bottom:0px"><!-- wp:group {"layout":{"type":"constrained","contentSize":"715px"}} -->
<div class="wp-block-group"><!-- wp:heading {"style":{"typography":{"fontSize":"clamp(32px, 8.7vw, 64px)","lineHeight":"1.09375","fontWeight":"700","textAlign":"center"}}} -->
<h2 class="wp-block-heading has-text-align-center" style="font-size:clamp(32px, 8.7vw, 64px);font-weight:700;line-height:1.09375">Healing hands. Compassionate hearts</h2>
<!-- /wp:heading --></div>
<!-- /wp:group -->

<!-- wp:brandy/slider {"slidesPerView":{"desktop":3.75,"tablet":2,"mobile":1},"gap":"30px","loop":false,"showArrows":false,"controlsPlacement":"grouped-below","controlsDots":"progressbar","fadeEdges":true,"controlsDotsColors":{"dotActive":"var:preset|color|brandy-muted-foreground","dotTrack":"var:preset|color|brandy-border"},"style":{"spacing":{"padding":{"right":"min(90px, 6.5vw)"}},"@tablet":{"spacing":{"padding":{"right":"0px"}}},"@mobile":{"spacing":{"padding":{"right":"0px"}}},"css":"\u0026{\u002d\u002dembla-controls-offset:56px}\u0026 .embla__viewport{\u002d\u002dembla-shadow-room:0px}\u0026 .embla__dots{\u002d\u002dembla-progressbar-height:6px;\u002d\u002dembla-progressbar-radius:10px}"}} -->
<!-- wp:brandy/slide -->
<div class="wp-block-brandy-slide brandy-slide embla__slide"><!-- wp:group {"style":{"spacing":{"blockGap":"19.036px"}},"layout":{"type":"default"}} -->
<div class="wp-block-group"><!-- wp:image {"sizeSlug":"full","linkDestination":"none","style":{"spacing":{"margin":{"top":"0px","bottom":"0px"}}}} -->
<figure class="wp-block-image size-full" style="margin-top:0px;margin-bottom:0px"><img src="https://demo.wpbookster.com/wp-content/uploads/bookster-assets/templates/spa/therapists-photo-1-emma.webp" alt="Emma Lawson, lead massage therapist, arms folded in a warm candlelit treatment room"/></figure>
<!-- /wp:image -->

<!-- wp:paragraph {"style":{"typography":{"fontSize":"24px","lineHeight":"1.0833333","fontWeight":"500","textAlign":"center"}}} -->
<p class="has-text-align-center" style="font-size:24px;font-weight:500;line-height:1.0833333">Emma Lawson</p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"style":{"typography":{"fontSize":"16px","lineHeight":"1.25","textAlign":"center"},"spacing":{"margin":{"top":"10.508px"}}}} -->
<p class="has-text-align-center" style="margin-top:10.508px;font-size:16px;line-height:1.25">Lead Massage Therapist</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group --></div>
<!-- /wp:brandy/slide -->

<!-- wp:brandy/slide -->
<div class="wp-block-brandy-slide brandy-slide embla__slide"><!-- wp:group {"style":{"spacing":{"blockGap":"19.036px"}},"layout":{"type":"default"}} -->
<div class="wp-block-group"><!-- wp:image {"sizeSlug":"full","linkDestination":"none","style":{"spacing":{"margin":{"top":"0px","bottom":"0px"}}}} -->
<figure class="wp-block-image size-full" style="margin-top:0px;margin-bottom:0px"><img src="https://demo.wpbookster.com/wp-content/uploads/bookster-assets/templates/spa/therapists-photo-2.webp" alt="Sophia Grant, facial and skincare therapist, standing in a softly lit treatment room"/></figure>
<!-- /wp:image -->

<!-- wp:paragraph {"style":{"typography":{"fontSize":"24px","lineHeight":"1.0833333","fontWeight":"500","textAlign":"center"}}} -->
<p class="has-text-align-center" style="font-size:24px;font-weight:500;line-height:1.0833333">Sophia Grant</p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"style":{"typography":{"fontSize":"16px","lineHeight":"1.25","textAlign":"center"},"spacing":{"margin":{"top":"10.508px"}}}} -->
<p class="has-text-align-center" style="margin-top:10.508px;font-size:16px;line-height:1.25">Facial &amp; Skincare Therapist</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group --></div>
<!-- /wp:brandy/slide -->

<!-- wp:brandy/slide -->
<div class="wp-block-brandy-slide brandy-slide embla__slide"><!-- wp:group {"style":{"spacing":{"blockGap":"19.036px"}},"layout":{"type":"default"}} -->
<div class="wp-block-group"><!-- wp:image {"sizeSlug":"full","linkDestination":"none","style":{"spacing":{"margin":{"top":"0px","bottom":"0px"}}}} -->
<figure class="wp-block-image size-full" style="margin-top:0px;margin-bottom:0px"><img src="https://demo.wpbookster.com/wp-content/uploads/bookster-assets/templates/spa/therapists-photo-3.webp" alt="Mia Coleman, body treatment specialist, holding a rolled warm towel"/></figure>
<!-- /wp:image -->

<!-- wp:paragraph {"style":{"typography":{"fontSize":"24px","lineHeight":"1.0833333","fontWeight":"500","textAlign":"center"}}} -->
<p class="has-text-align-center" style="font-size:24px;font-weight:500;line-height:1.0833333">Mia Coleman</p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"style":{"typography":{"fontSize":"16px","lineHeight":"1.25","textAlign":"center"},"spacing":{"margin":{"top":"10.508px"}}}} -->
<p class="has-text-align-center" style="margin-top:10.508px;font-size:16px;line-height:1.25">Body Treatment Specialist</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group --></div>
<!-- /wp:brandy/slide -->

<!-- wp:brandy/slide -->
<div class="wp-block-brandy-slide brandy-slide embla__slide"><!-- wp:group {"style":{"spacing":{"blockGap":"19.036px"}},"layout":{"type":"default"}} -->
<div class="wp-block-group"><!-- wp:image {"sizeSlug":"full","linkDestination":"none","style":{"spacing":{"margin":{"top":"0px","bottom":"0px"}}}} -->
<figure class="wp-block-image size-full" style="margin-top:0px;margin-bottom:0px"><img src="https://demo.wpbookster.com/wp-content/uploads/bookster-assets/templates/spa/therapists-photo-4.webp" alt="Lily Bennett, wellness and holistic therapist, in a plant filled treatment room"/></figure>
<!-- /wp:image -->

<!-- wp:paragraph {"style":{"typography":{"fontSize":"24px","lineHeight":"1.0833333","fontWeight":"500","textAlign":"center"}}} -->
<p class="has-text-align-center" style="font-size:24px;font-weight:500;line-height:1.0833333">Lily Bennett</p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"style":{"typography":{"fontSize":"16px","lineHeight":"1.25","textAlign":"center"},"spacing":{"margin":{"top":"10.508px"}}}} -->
<p class="has-text-align-center" style="margin-top:10.508px;font-size:16px;line-height:1.25">Wellness &amp; Holistic Therapist</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group --></div>
<!-- /wp:brandy/slide -->
<!-- /wp:brandy/slider --></div>
<!-- /wp:group -->
