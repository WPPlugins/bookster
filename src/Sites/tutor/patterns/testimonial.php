<?php
/**
 * Title: Bookster Tutor Testimonial
 * Slug: bookster/tutor-testimonial
 * Categories: bookster, brandy-testimonials
 * Description: A headingless review band on the page white: a full-height rounded photograph at left, and at right a five-star strip, a large serif quote, the parent's name and review source, and the two round arrows that step a three-review slider.
 * Keywords: brandy, bookster, tutor, testimonial, review, quote, slider, arrows, rating, stars, parent, social proof
 * Viewport Width: 1920
 *
 * The band draws ONE quote under a live prev/next pair, so the arrows are a
 * content contract, not decoration (Idiom 22): two more reviews are authored
 * in the drawn one's voice and the slider carries three real slides. The photo
 * stays outside the slider because the design puts the arrow control INSIDE
 * the right-hand content stack (120:6743 is the last child of 120:6730) and
 * leaves the photograph a sibling rectangle named "img" — the arrows page the
 * quote column, not the picture.
 *
 * The stars are brandy/testimonial-rating, not the exported strip: at
 * size 32px / spacing 10px it measures the drawn 200x30 exactly, in the drawn
 * #FACC15, with no asset to ship.
 *
 * `grouped-below` puts the control row in flow so --embla-controls-offset IS
 * the drawn 40px gap under the byline; width:fit-content is what left-aligns
 * it (the block centres it), and position:static !important is needed because
 * .embla__button--prev{left:-20px} survives every grouped placement.
 */
?>

<!-- wp:group {"metadata":{"name":"Tutor Testimonial","categories":["bookster","brandy-testimonials"],"patternName":"bookster/tutor-testimonial"},"align":"full","style":{"spacing":{"padding":{"top":"135px","bottom":"0px"}},"typography":{"lineHeight":"0"}},"layout":{"type":"constrained","contentSize":"1440px"},"anchor":"testimonial"} -->
<div class="wp-block-group alignfull" id="testimonial" style="padding-top:135px;padding-bottom:0px;line-height:0"><!-- wp:columns {"verticalAlignment":"top","style":{"spacing":{"blockGap":{"top":"50px","left":"100px"}}}} -->
<div class="wp-block-columns are-vertically-aligned-top"><!-- wp:column {"verticalAlignment":"top","width":"48.9583%","layout":{"type":"default"}} -->
<div class="wp-block-column is-vertically-aligned-top" style="flex-basis:48.9583%"><!-- wp:image {"sizeSlug":"full","linkDestination":"none","style":{"spacing":{"margin":{"top":"0px","bottom":"0px"}}}} -->
<figure class="wp-block-image size-full" style="margin-top:0px;margin-bottom:0px"><img src="https://demo.wpbookster.com/wp-content/uploads/bookster-assets/templates/tutor/testimonial-testimonial-photo.webp" alt="A smiling parent seated in a bright room"/></figure>
<!-- /wp:image --></div>
<!-- /wp:column -->

<!-- wp:column {"verticalAlignment":"top","width":"44.0972%","style":{"spacing":{"padding":{"top":"14.77px"}}},"layout":{"type":"default"}} -->
<div class="wp-block-column is-vertically-aligned-top" style="padding-top:14.77px;flex-basis:44.0972%"><!-- wp:brandy/testimonials {"slides":{"desktop":1,"tablet":1,"mobile":1},"navigation":{"enabled":true,"size":"50px","iconSize":"14px"},"itemsSpacing":"100px","pagination":{"enabled":false},"controlsPlacement":"grouped-below","controlsNav":"default","controlsNavColors":{"icon":"var:preset|color|white","iconHover":"var:preset|color|white","background":"var:preset|color|brandy-foreground","backgroundHover":"var:preset|color|brandy-primary"},"scrollbar":{"enabled":false},"autoPlay":false,"metadata":{"name":"Testimonial slider"},"style":{"css":"\u0026{\u002d\u002dembla-controls-offset:33.477px;\u002d\u002dembla-controls-gap:20px;\u002d\u002dembla-button-shadow:none;\u002d\u002dembla-button-shadow-hover:none}\u0026 .embla__viewport{\u002d\u002dembla-shadow-room:0px}\u0026 .embla__controls{width:fit-content}\u0026 .embla__controls .embla__button{position:static !important}\u0026 .embla__button\u002d\u002dprev{\u002d\u002dembla-nav-bg-color:var(\u002d\u002dwp\u002d\u002dpreset\u002d\u002dcolor\u002d\u002dwhite);\u002d\u002dembla-nav-icon-color:var(\u002d\u002dwp\u002d\u002dpreset\u002d\u002dcolor\u002d\u002dbrandy-foreground);\u002d\u002dembla-nav-bg-color-hover:var(\u002d\u002dwp\u002d\u002dpreset\u002d\u002dcolor\u002d\u002dbrandy-gray-1);\u002d\u002dembla-nav-icon-color-hover:var(\u002d\u002dwp\u002d\u002dpreset\u002d\u002dcolor\u002d\u002dbrandy-foreground);\u002d\u002dembla-button-border:1px solid #E5E6EA;\u002d\u002dembla-button-border-hover:1px solid #E5E6EA}\u0026 .embla__button\u002d\u002dnext{\u002d\u002dembla-button-shadow:0 10px 25px rgba(0,7,41,0.12);\u002d\u002dembla-button-shadow-hover:0 10px 25px rgba(0,7,41,0.18)}"}} -->
<!-- wp:brandy/testimonial-card {"style":{"spacing":{"padding":{"top":"0px","right":"0px","bottom":"0px","left":"0px"},"blockGap":"0px"}},"metadata":{"name":"Testimonial 1"},"layout":{"type":"default"}} -->
<div class="wp-block-brandy-testimonial-card embla__slide" style="padding-top:0px;padding-right:0px;padding-bottom:0px;padding-left:0px"><!-- wp:brandy/testimonial-rating {"size":"32px","activeColor":"#FACC15","defaultColor":"#FACC15","spacing":"10px","style":{"typography":{"lineHeight":"0"}}} /-->

<!-- wp:paragraph {"style":{"typography":{"fontSize":"clamp(22px, 2.2222vw, 32px)","lineHeight":"1.4375","fontWeight":"400"},"spacing":{"margin":{"top":"27.13px","bottom":"0px"}}},"textColor":"brandy-foreground","fontFamily":"lora"} -->
<p class="has-brandy-foreground-color has-text-color has-lora-font-family" style="margin-top:27.13px;margin-bottom:0px;font-size:clamp(22px, 2.2222vw, 32px);font-weight:400;line-height:1.4375">“I’ve tried many English courses before, but this one really stands out. The lessons are easy to understand, well-structured, and very practical. After a few weeks, I felt much more confident speaking English in daily conversations”</p>
<!-- /wp:paragraph -->

<!-- wp:group {"metadata":{"name":"Byline"},"style":{"spacing":{"blockGap":"0px","margin":{"top":"19.751px","bottom":"0px"}}},"layout":{"type":"default"}} -->
<div class="wp-block-group" style="margin-top:19.751px;margin-bottom:0px"><!-- wp:paragraph {"style":{"typography":{"fontSize":"18px","lineHeight":"1.602","fontWeight":"600"}},"textColor":"brandy-foreground"} -->
<p class="has-brandy-foreground-color has-text-color" style="font-size:18px;font-weight:600;line-height:1.602">Sophia Williams</p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"style":{"color":{"text":"#565754"},"typography":{"fontSize":"14px","lineHeight":"1.574","fontWeight":"400"}}} -->
<p class="has-text-color" style="color:#565754;font-size:14px;font-weight:400;line-height:1.574">Parent review, verified on Google</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group --></div>
<!-- /wp:brandy/testimonial-card -->

<!-- wp:brandy/testimonial-card {"style":{"spacing":{"padding":{"top":"0px","right":"0px","bottom":"0px","left":"0px"},"blockGap":"0px"}},"metadata":{"name":"Testimonial 2"},"layout":{"type":"default"}} -->
<div class="wp-block-brandy-testimonial-card embla__slide" style="padding-top:0px;padding-right:0px;padding-bottom:0px;padding-left:0px"><!-- wp:brandy/testimonial-rating {"size":"32px","activeColor":"#FACC15","defaultColor":"#FACC15","spacing":"10px","style":{"typography":{"lineHeight":"0"}}} /-->

<!-- wp:paragraph {"style":{"typography":{"fontSize":"clamp(22px, 2.2222vw, 32px)","lineHeight":"1.4375","fontWeight":"400"},"spacing":{"margin":{"top":"27.13px","bottom":"0px"}}},"textColor":"brandy-foreground","fontFamily":"lora"} -->
<p class="has-brandy-foreground-color has-text-color has-lora-font-family" style="margin-top:27.13px;margin-bottom:0px;font-size:clamp(22px, 2.2222vw, 32px);font-weight:400;line-height:1.4375">“Booking used to be the hardest part of it. I picked a slot on a Sunday evening and my daughter sat down with her tutor two days later. She now asks when the next session is, which is not a sentence I expected to write.”</p>
<!-- /wp:paragraph -->

<!-- wp:group {"metadata":{"name":"Byline"},"style":{"spacing":{"blockGap":"0px","margin":{"top":"19.751px","bottom":"0px"}}},"layout":{"type":"default"}} -->
<div class="wp-block-group" style="margin-top:19.751px;margin-bottom:0px"><!-- wp:paragraph {"style":{"typography":{"fontSize":"18px","lineHeight":"1.602","fontWeight":"600"}},"textColor":"brandy-foreground"} -->
<p class="has-brandy-foreground-color has-text-color" style="font-size:18px;font-weight:600;line-height:1.602">Rachel Nguyen</p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"style":{"color":{"text":"#565754"},"typography":{"fontSize":"14px","lineHeight":"1.574","fontWeight":"400"}}} -->
<p class="has-text-color" style="color:#565754;font-size:14px;font-weight:400;line-height:1.574">Parent review, verified on Google</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group --></div>
<!-- /wp:brandy/testimonial-card -->

<!-- wp:brandy/testimonial-card {"style":{"spacing":{"padding":{"top":"0px","right":"0px","bottom":"0px","left":"0px"},"blockGap":"0px"}},"metadata":{"name":"Testimonial 3"},"layout":{"type":"default"}} -->
<div class="wp-block-brandy-testimonial-card embla__slide" style="padding-top:0px;padding-right:0px;padding-bottom:0px;padding-left:0px"><!-- wp:brandy/testimonial-rating {"size":"32px","activeColor":"#FACC15","defaultColor":"#FACC15","spacing":"10px","style":{"typography":{"lineHeight":"0"}}} /-->

<!-- wp:paragraph {"style":{"typography":{"fontSize":"clamp(22px, 2.2222vw, 32px)","lineHeight":"1.4375","fontWeight":"400"},"spacing":{"margin":{"top":"27.13px","bottom":"0px"}}},"textColor":"brandy-foreground","fontFamily":"lora"} -->
<p class="has-brandy-foreground-color has-text-color has-lora-font-family" style="margin-top:27.13px;margin-bottom:0px;font-size:clamp(22px, 2.2222vw, 32px);font-weight:400;line-height:1.4375">“My son was the quiet one at the back of a big class, so I worried a tutor would only add pressure. Instead the sessions stayed small and unhurried, and last term he began answering on his own. His teacher noticed first.”</p>
<!-- /wp:paragraph -->

<!-- wp:group {"metadata":{"name":"Byline"},"style":{"spacing":{"blockGap":"0px","margin":{"top":"19.751px","bottom":"0px"}}},"layout":{"type":"default"}} -->
<div class="wp-block-group" style="margin-top:19.751px;margin-bottom:0px"><!-- wp:paragraph {"style":{"typography":{"fontSize":"18px","lineHeight":"1.602","fontWeight":"600"}},"textColor":"brandy-foreground"} -->
<p class="has-brandy-foreground-color has-text-color" style="font-size:18px;font-weight:600;line-height:1.602">Daniel Brooks</p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"style":{"color":{"text":"#565754"},"typography":{"fontSize":"14px","lineHeight":"1.574","fontWeight":"400"}}} -->
<p class="has-text-color" style="color:#565754;font-size:14px;font-weight:400;line-height:1.574">Parent review, verified on Google</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group --></div>
<!-- /wp:brandy/testimonial-card -->
<!-- /wp:brandy/testimonials --></div>
<!-- /wp:column --></div>
<!-- /wp:columns --></div>
<!-- /wp:group -->
