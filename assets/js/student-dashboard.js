/**
 * Student Dashboard v2 — animation layer.
 * Scoped entirely to elements with [data-dash2-*] attributes on
 * student/dashboard.php. Does not touch any shared/global behavior.
 */
document.addEventListener('DOMContentLoaded', function () {
  // Animated count-up for KPI numbers.
  document.querySelectorAll('[data-count-to]').forEach(function (el) {
    var target = parseInt(el.getAttribute('data-count-to'), 10) || 0;
    var duration = 700;
    var start = null;
    function step(ts) {
      if (!start) start = ts;
      var progress = Math.min((ts - start) / duration, 1);
      el.textContent = Math.round(progress * target);
      if (progress < 1) requestAnimationFrame(step);
    }
    requestAnimationFrame(step);
  });

  // Animate SVG ring/donut strokes from 0 to their real value after the
  // browser has painted the initial (zeroed) state, so the fill visibly draws in.
  document.querySelectorAll('[data-final-offset]').forEach(function (circle) {
    var finalOffset = circle.getAttribute('data-final-offset');
    requestAnimationFrame(function () {
      requestAnimationFrame(function () {
        circle.style.strokeDashoffset = finalOffset;
      });
    });
  });

  // Animate the verification status bars from 0 to their real width.
  document.querySelectorAll('[data-final-width]').forEach(function (bar) {
    var finalWidth = bar.getAttribute('data-final-width');
    requestAnimationFrame(function () {
      requestAnimationFrame(function () {
        bar.style.width = finalWidth;
      });
    });
  });
});
