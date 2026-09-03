// load in footer, if manualButtons exist, lazy load the module @bookster/block-booking-button

document.addEventListener('DOMContentLoaded', () => {
  const blocks = document.querySelectorAll('.wp-block-bookster-booking-button');
  const shortcodes = document.querySelectorAll('.shortcode-bookster-booking-button');
  const manualButtons = document.querySelectorAll('.bookster-booking-button');

  if (blocks.length > 0 || shortcodes.length > 0 || manualButtons.length > 0) {
    import('@bookster/block-booking-button')
      .then((module) => {
        if (typeof module.init === 'function') {
          module.init();
        }
      })
      .catch((e) => {
        console.error('Failed to load Booking Form module', e);
      });
  }
});
