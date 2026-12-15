/**
 * @file
 * Book page behaviours (Sprint 5 TX20), ported from D7's
 * shanti_sarvaka_texts/js/shanti_texts.js without its jQuery plugins:
 * - Contents follows the reading position: the entry of a section title in
 *   view gets .toc-selected and is scrolled into the sidebar's view
 *   (D7: jquery.inview + jquery.scrollTo; here IntersectionObserver).
 * - On load, jump to the URL's #shanti-texts-<id> anchor (D7 re-set
 *   location.href, since the body pane scrolls on its own).
 * - Hovering an edit button highlights its Contents entry.
 * - The full-view button hides the site banner, title area and footer.
 */
((Drupal, once) => {
  /**
   * Scrolls an element into view inside its scrolling ancestor only.
   */
  function scrollWithin(container, element, offset) {
    const top = element.getBoundingClientRect().top - container.getBoundingClientRect().top;
    container.scrollTop += top - offset;
  }

  Drupal.behaviors.mandalaTextsBookPage = {
    attach(context) {
      once('mandala-texts-book', '#shanti-texts-container', context).forEach((container) => {
        const body = container.querySelector('#shanti-texts-body');
        const sidebar = container.querySelector('#shanti-texts-sidebar .tab-content');

        // Size the two panes to the window below their top (CSS uses it
        // from 992px only).
        const footer = document.querySelector('footer.footer');
        const size = () => {
          const top = container.getBoundingClientRect().top + window.scrollY;
          const below = footer && footer.offsetParent ? footer.offsetHeight : 0;
          container.style.setProperty('--shanti-texts-height', `${Math.max(window.innerHeight - top - below - 8, 300)}px`);
        };
        size();
        window.addEventListener('resize', Drupal.debounce ? Drupal.debounce(size, 100) : size);

        // Contents follows the section titles in view.
        if ('IntersectionObserver' in window) {
          const observer = new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
              const id = entry.target.parentElement.id.replace('shanti-texts-', '');
              const item = document.getElementById(`shanti-texts-toc-${id}`);
              if (!item) {
                return;
              }
              if (entry.isIntersecting) {
                container.querySelectorAll('#shanti-texts-toc .solo').forEach((el) => el.classList.remove('toc-selected', 'solo'));
                item.classList.add('toc-selected');
                if (sidebar && item.offsetParent) {
                  scrollWithin(sidebar, item, 130);
                }
              }
              else if (container.querySelectorAll('#shanti-texts-toc .toc-selected').length === 1) {
                // Keep the last one marked until another comes into view.
                item.classList.add('solo');
              }
              else {
                item.classList.remove('toc-selected');
              }
            });
          });
          container.querySelectorAll('.shanti-texts-section-title').forEach((title) => observer.observe(title));
        }

        // Jump to the requested section.
        const hash = decodeURIComponent(window.location.hash.slice(1));
        if (hash) {
          const target = document.getElementById(hash) || document.getElementsByName(hash)[0];
          if (target) {
            if (body && body.scrollHeight > body.clientHeight) {
              scrollWithin(body, target, 0);
              // The browser's own jump scrolls the window too, possibly
              // after this runs; undo it now and once the page has loaded.
              window.scrollTo(0, 0);
              window.addEventListener('load', () => {
                scrollWithin(body, target, 0);
                window.scrollTo(0, 0);
              }, { once: true });
            }
            else {
              target.scrollIntoView();
            }
          }
        }

        // Edit buttons highlight their Contents entry.
        container.querySelectorAll('#shanti-texts-toc .shanti-texts-section-controls > a').forEach((link) => {
          const li = link.closest('li');
          if (li) {
            link.addEventListener('mouseenter', () => li.classList.add('active'));
            link.addEventListener('mouseleave', () => li.classList.remove('active'));
          }
        });

        // Full view.
        const fullview = container.querySelector('.fullview');
        if (fullview) {
          fullview.addEventListener('click', () => {
            document.body.classList.toggle('shanti-texts-fullview');
            fullview.classList.toggle('expanded-view');
            size();
          });
        }
      });
    },
  };
})(Drupal, once);
