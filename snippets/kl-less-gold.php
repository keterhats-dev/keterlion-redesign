<?php
/**
 * KL: פחות זהב (17.12.2026). Code Snippets, front-end. המקור: snippets/kl-less-gold.php ב-repository.
 * אושר אחרי הדמיה של לפני ואחרי (mockups/less-gold, https://claude.ai/artifact/FF9C1H8ojnurH8f2oQgjHj): "מאשר, כולל סטודיו".
 *
 * הזהב נשאר רק בנגיעות קטנות: הנקודה אחרי הלוגו ואחרי כותרות, ✱ בפס הרץ, הפס הקצר לפני כותרת קטנה,
 * המספר על הסל ומסגרת הפוקוס במקלדת. כל השאר עובר לשחור, לבן, שמנת או אפור.
 * הכללים כאן רק דורסים צבעים: הם לא משנים גדלים או מבנה. לביטול: לכבות את הקטע.
 */
add_action( 'wp_head', function () {
	?>
<style id="kl-less-gold">
/* top bar text: white */
html body .elementor .e-120f109-ca092ac.e-120f109-ca092ac{color:#fff !important}

/* header menu: hover text and the hover/active underline black (the underline was the old #A88A4E) */
html body .elementor-location-header .elementor-nav-menu--main .elementor-item.elementor-item.elementor-item:is(:hover,:focus){color:#171717 !important}
html body .elementor-location-header .elementor-nav-menu--main .elementor-item.elementor-item::before,
html body .elementor-location-header .elementor-nav-menu--main .elementor-item.elementor-item::after{background-color:#171717 !important;border-color:#171717 !important}

/* text links: the underline follows the text colour */
html body a[href][href]{text-decoration-color:currentColor !important}
html body .kl-link.kl-link{text-decoration-color:currentColor !important}
html body .zakeke-cart-edit a::after{text-decoration-color:currentColor !important}
html body .elementor-location-footer .elementor-widget-nav-menu a.elementor-item.elementor-item.elementor-item:is(:hover,:focus){text-decoration-color:#171717 !important}

/* "all hats ←" style links: black underline */
html body a[data-id="fb8ef72"][data-id][data-id][data-id],html body a[data-id="a175427"][data-id][data-id][data-id],
html body a[data-id="53bffe9"][data-id][data-id][data-id],html body a[data-id="ef9b815"][data-id][data-id][data-id],
html body .kl-fs-nav a[href]{border-bottom-color:#171717 !important}

/* product tags ("חדש", "+ כובע צמר מתנה"): white text on black */
html body ul.products li.product a.woocommerce-LoopProduct-link.woocommerce-LoopProduct-link::before{color:#fff !important}
html body .kl-warm-tag.kl-warm-tag{color:#fff !important}

/* B2B on the home page: the quote button white, WhatsApp a white outline */
html body .elementor .e-7e3fa10-a8f526e.e-7e3fa10-a8f526e{background-color:#fff !important;color:#171717 !important;border-color:#fff !important}
html body .elementor .e-ac0cdcd-772a419.e-ac0cdcd-772a419{background-color:transparent !important;color:#fff !important;border:1px solid #fff !important}

/* small headings on black: cream; the B2B step numbers on a light ground: grey */
html body .elementor :is(.e-1882922-190a160,.e-294f0d3-b64b088):is(.e-1882922-190a160,.e-294f0d3-b64b088){color:#F4EEE1 !important}
html body .elementor :is(.e-b923ca6-7c14f51,.e-dacf8b6-398ef95,.e-73d2f48-97360e8,.e-d4fe195-cfc7115):is(.e-b923ca6-7c14f51,.e-dacf8b6-398ef95,.e-73d2f48-97360e8,.e-d4fe195-cfc7115){color:#6B6B69 !important}

/* contact page: the icons on black white, the hover text cream */
html body .elementor-16529 .elementor-element-4400010 .elementor-icon-list-icon.elementor-icon-list-icon :is(i,svg,path){color:#fff !important;fill:#fff !important}
html body .elementor-16529 .elementor-element-4400010 .elementor-icon-list-item.elementor-icon-list-item:hover .elementor-icon-list-text{color:#F4EEE1 !important}

/* footer club button hover (was #A88A4E) */
html body .elementor-location-footer [data-id="9f92550"] :is(.elementor-button[type="submit"],.e-form__buttons__wrapper__button-next):hover{background-color:#000 !important}

/* cart and checkout: notice icons black, links in the black toast white, checkout numbers and note lines black */
html body:is(.woocommerce-cart,.woocommerce-checkout,.woocommerce-account) :is(.woocommerce-message,.woocommerce-info).woocommerce::before,
html body:is(.woocommerce-cart,.woocommerce-checkout,.woocommerce-account) .woocommerce :is(.woocommerce-message,.woocommerce-info)::before,
html body:is(.woocommerce-cart,.woocommerce-checkout,.woocommerce-account) :is(.woocommerce-message,.woocommerce-info):is(.woocommerce-message,.woocommerce-info)::before{color:#171717 !important}
html body .woocommerce-notices-wrapper .woocommerce-message.woocommerce-message a{color:#fff !important}
html body .woocommerce-notices-wrapper .woocommerce-message.woocommerce-message a.button{color:#fff !important;border-color:#fff !important}
html body.woocommerce-checkout :is(.kl-blk h3,.kl-h3) i{color:#171717 !important}
html body.woocommerce-checkout :is(.kl-pick-note,.kl-abroad-note){border-right-color:#171717 !important}

/* studio landing (KL Studio): black marquee with gold ✱, white sticker, black ✓ instead of a gold frame */
html body .kll .mq.mq{background:#171717 !important;color:#fff !important}
html body .kll .mq.mq i{color:#AE8E42 !important}
html body .kll .top .sticker.sticker{background:#fff !important;color:#171717 !important}
html body .kll .band .kind.on.on{outline:none !important}
html body .kll .band .kind .ck.ck{background:#171717 !important;color:#fff !important}
html body .kll .kl-tag.kl-tag{color:#fff !important}
html body .kll .one .lbl em{color:#171717 !important}
html body .kll .more.more{box-shadow:inset 0 -1px #171717 !important}
</style>
	<?php
}, 999 );
