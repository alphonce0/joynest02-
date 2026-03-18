    </main>

    <?php
      $joynestEmail = 'houserenting@gmail.com';
      $joynestPhoneDisplay = '+255 625 605 067';
      $joynestPhoneLink = '+255625605067';
    ?>
    <footer class="site-footer">
      <style>
        .joy-footer {
          display: grid;
          gap: 18px;
        }

        .joy-footer-banner {
          position: relative;
          overflow: hidden;
          padding: 26px 28px;
          border-radius: 30px;
          background:
            radial-gradient(circle at top left, rgba(255, 186, 92, 0.35), transparent 28%),
            radial-gradient(circle at bottom right, rgba(245, 111, 82, 0.22), transparent 30%),
            linear-gradient(135deg, #fff4df, #ffffff 42%, #fff0f6 100%);
          border: 1px solid rgba(0, 0, 0, 0.04);
          box-shadow: var(--shell-shadow);
        }

        body.dark-mode .joy-footer-banner {
          background:
            radial-gradient(circle at top left, rgba(255, 186, 92, 0.18), transparent 28%),
            radial-gradient(circle at bottom right, rgba(245, 111, 82, 0.16), transparent 30%),
            linear-gradient(135deg, rgba(27, 24, 42, 0.98), rgba(22, 18, 34, 0.96));
          border-color: var(--shell-line);
        }

        .joy-footer-banner::after {
          content: '';
          position: absolute;
          inset: auto -70px -70px auto;
          width: 220px;
          height: 220px;
          border-radius: 999px;
          background: rgba(255, 255, 255, 0.24);
          filter: blur(10px);
        }

        .joy-footer-banner h3 {
          margin: 0;
          font-family: 'Sora', sans-serif;
          font-size: clamp(1.5rem, 2.6vw, 2.35rem);
          line-height: 1.1;
          max-width: 680px;
        }

        .joy-footer-banner p {
          margin: 12px 0 0;
          color: var(--shell-muted);
          max-width: 760px;
          line-height: 1.75;
          font-size: 1rem;
        }

        .joy-footer-actions {
          display: flex;
          flex-wrap: wrap;
          gap: 12px;
          margin-top: 20px;
        }

        .joy-footer-main {
          display: grid;
          grid-template-columns: 1.2fr 0.9fr 0.9fr 1fr;
          gap: 18px;
          padding: 28px;
          border-radius: 30px;
          background:
            radial-gradient(circle at top right, rgba(246, 166, 60, 0.18), transparent 30%),
            linear-gradient(135deg, rgba(255,255,255,0.96), rgba(249,244,255,0.98));
          border: 1px solid var(--shell-line);
          box-shadow: var(--shell-shadow);
        }

        body.dark-mode .joy-footer-main {
          background:
            radial-gradient(circle at top right, rgba(246,166,60,0.14), transparent 30%),
            linear-gradient(135deg, rgba(31,23,50,0.96), rgba(24,18,39,0.96));
        }

        .joy-footer h4 {
          margin: 0 0 12px;
          font-family: 'Sora', sans-serif;
          font-size: 1rem;
        }

        .joy-footer p,
        .joy-footer a,
        .joy-footer li {
          color: var(--shell-muted);
          line-height: 1.7;
          margin: 0;
        }

        .joy-footer ul a {
          display: inline-flex;
          align-items: center;
          gap: 8px;
          padding: 4px 0;
          border-radius: 12px;
          transition: transform .2s ease, color .2s ease, letter-spacing .2s ease;
        }

        .joy-footer ul a:hover,
        .joy-footer ul a:focus-visible {
          transform: translateX(4px);
          color: var(--shell-text);
          letter-spacing: 0.01em;
          outline: none;
        }

        .joy-footer-brand {
          display: flex;
          align-items: center;
          gap: 12px;
          margin-bottom: 12px;
          padding: 10px 12px;
          border-radius: 20px;
          transition: transform .2s ease, background .2s ease;
        }

        .joy-footer-brand:hover,
        .joy-footer-brand:focus-visible {
          transform: translateY(-1px);
          background: rgba(15, 97, 116, 0.08);
          outline: none;
        }

        .joy-footer-brand img {
          width: 52px;
          height: 52px;
          object-fit: contain;
          border-radius: 16px;
          background: rgba(255,255,255,0.72);
          padding: 6px;
          box-shadow: 0 10px 24px rgba(15, 97, 116, 0.12);
        }

        .joy-footer strong.brand {
          display: inline-block;
          font-family: 'Sora', sans-serif;
          font-size: 1.65rem;
          color: var(--shell-text);
          margin-bottom: 2px;
        }

        .joy-footer-brand span {
          display: block;
          color: var(--shell-muted);
          font-size: 0.82rem;
          letter-spacing: 0.08em;
          text-transform: uppercase;
          font-weight: 800;
        }

        .joy-footer ul {
          list-style: none;
          padding: 0;
          margin: 0;
          display: grid;
          gap: 10px;
        }

        .footer-promise {
          display: grid;
          gap: 10px;
          margin-top: 16px;
        }

        .footer-promise div {
          padding: 12px 14px;
          border-radius: 18px;
          background: rgba(141, 91, 255, 0.08);
          border: 1px solid var(--shell-line);
        }

        .footer-promise strong {
          display: block;
          color: var(--shell-text);
          font-size: 0.95rem;
        }

        .footer-contact-card {
          display: grid;
          gap: 12px;
          padding: 18px;
          border-radius: 22px;
          background: linear-gradient(135deg, rgba(255, 241, 214, 0.95), rgba(255, 255, 255, 0.95));
          border: 1px solid var(--shell-line);
          margin-top: 12px;
        }

        body.dark-mode .footer-contact-card {
          background: linear-gradient(135deg, rgba(54, 39, 18, 0.55), rgba(31, 24, 46, 0.76));
        }

        .footer-contact-item {
          display: flex;
          gap: 12px;
          align-items: flex-start;
        }

        .footer-contact-item i {
          width: 42px;
          height: 42px;
          display: inline-flex;
          align-items: center;
          justify-content: center;
          border-radius: 14px;
          background: var(--shell-card-strong);
          border: 1px solid var(--shell-line);
          color: var(--shell-brand);
          flex: 0 0 auto;
        }

        .footer-social {
          display: flex;
          flex-wrap: wrap;
          gap: 10px;
          margin-top: 16px;
        }

        .footer-social a {
          width: 44px;
          height: 44px;
          display: inline-flex;
          align-items: center;
          justify-content: center;
          border-radius: 14px;
          background: var(--shell-card-strong);
          border: 1px solid var(--shell-line);
          color: var(--shell-brand);
          box-shadow: 0 10px 22px rgba(15, 97, 116, 0.08);
          transition: transform .2s ease, border-color .2s ease, background .2s ease, box-shadow .2s ease, color .2s ease;
        }

        .footer-social a:hover,
        .footer-social a:focus-visible {
          transform: translateY(-2px) scale(1.03);
          border-color: rgba(15, 97, 116, 0.28);
          background: linear-gradient(135deg, rgba(245, 138, 7, 0.14), rgba(15, 97, 116, 0.1));
          box-shadow: 0 16px 28px rgba(15, 97, 116, 0.16);
          color: var(--shell-brand-2);
          outline: none;
        }

        .footer-nav-pills {
          display: flex;
          flex-wrap: wrap;
          gap: 10px;
          margin-top: 18px;
        }

        .footer-nav-pills a {
          display: inline-flex;
          align-items: center;
          gap: 8px;
          padding: 10px 14px;
          border-radius: 999px;
          background: var(--shell-card-strong);
          border: 1px solid var(--shell-line);
          color: var(--shell-text);
          font-weight: 700;
          box-shadow: 0 10px 22px rgba(15, 97, 116, 0.08);
          transition: transform .2s ease, border-color .2s ease, box-shadow .2s ease, background .2s ease, color .2s ease;
        }

        .footer-nav-pills a:hover,
        .footer-nav-pills a:focus-visible {
          transform: translateY(-2px);
          border-color: rgba(15, 97, 116, 0.26);
          background: linear-gradient(135deg, rgba(245, 138, 7, 0.12), rgba(15, 97, 116, 0.08));
          box-shadow: 0 16px 30px rgba(15, 97, 116, 0.14);
          color: var(--shell-brand-2);
          outline: none;
        }

        .footer-bottom-line {
          margin-top: 16px;
          padding: 16px 18px 0;
          border-top: 1px solid var(--shell-line);
          color: var(--shell-muted);
          font-size: 0.92rem;
          display: flex;
          justify-content: space-between;
          gap: 12px;
          flex-wrap: wrap;
        }

        @media (max-width: 1080px) {
          .joy-footer-main {
            grid-template-columns: 1fr 1fr;
          }
        }

        @media (max-width: 700px) {
          .joy-footer-main {
            grid-template-columns: 1fr;
            padding: 22px;
          }

          .joy-footer-banner {
            padding: 22px;
          }

          .footer-bottom-line {
            flex-direction: column;
          }
        }
      </style>

      <div class="joy-footer">
        <section class="joy-footer-banner">
          <span class="info-pill"><i class="fas fa-house-chimney-heart"></i> JoyNest for local and modern living</span>
          <h3>Local houses, modern homes, and direct booking that helps customers move faster with less stress.</h3>
          <p>JoyNest is built to help people remember one simple promise: find a good home quickly, clearly, and directly. No middlemen, no unnecessary barriers, just a better way to discover and secure the right place.</p>
          <div class="joy-footer-actions">
            <a class="btn-brand" href="houses.php"><i class="fas fa-building"></i> Browse Homes</a>
            <?php if (!empty($_SESSION['user'])): ?>
              <a class="btn-brand-outline" href="dashboard.php"><i class="fas fa-chart-line"></i> Open Dashboard</a>
            <?php else: ?>
              <a class="btn-brand-outline" href="register.php"><i class="fas fa-user-plus"></i> Join JoyNest</a>
            <?php endif; ?>
          </div>
        </section>

        <section class="joy-footer-main">
          <div>
            <a class="joy-footer-brand" href="index.php" aria-label="Open JoyNest home page from footer">
              <img src="uploads/joynest-logo.svg" alt="JoyNest logo">
              <div>
                <strong class="brand brand-joynest">JoyNest</strong>
              </div>
            </a>
            <p>Find your happy home through a platform designed for local housing and modern living. We connect customers directly to houses so they can search, preview, choose, and book faster.</p>
            <div class="footer-nav-pills">
              <a href="index.php"><i class="fas fa-house"></i> Home</a>
              <a href="houses.php"><i class="fas fa-building"></i> Houses</a>
              <a href="support.php"><i class="fas fa-life-ring"></i> Support</a>
            </div>
            <div class="footer-promise">
              <div><strong>Direct Access</strong><span>No intermediary delays between tenant and landlord.</span></div>
              <div><strong>Memorable Experience</strong><span>Simple browsing, attractive previews, and clear booking steps.</span></div>
              <div><strong>Local Focus</strong><span>Built to make finding houses in growing communities easier.</span></div>
            </div>
          </div>

          <div>
            <h4>What Customers Get</h4>
            <ul>
              <li>Local houses and modern homes</li>
              <li>Faster search and clear house previews</li>
              <li>Direct contact with fewer barriers</li>
              <li>Simple use on phone, tablet, and desktop</li>
            </ul>
          </div>

          <div>
            <h4>Quick Links</h4>
            <ul>
              <li><a href="index.php">Home</a></li>
              <li><a href="houses.php">Browse Houses</a></li>
              <li><a href="map.php">Find on Map</a></li>
              <li><a href="features.php">Features</a></li>
              <li><a href="support.php">Support</a></li>
            </ul>
          </div>

          <div>
            <h4>Contact Information</h4>
            <div class="footer-contact-card">
              <div class="footer-contact-item">
                <i class="fas fa-envelope"></i>
                <div>
                  <strong style="color:var(--shell-text);">Email</strong>
                  <a href="mailto:<?= htmlspecialchars($joynestEmail) ?>"><?= htmlspecialchars($joynestEmail) ?></a>
                </div>
              </div>
              <div class="footer-contact-item">
                <i class="fas fa-phone"></i>
                <div>
                  <strong style="color:var(--shell-text);">Phone</strong>
                  <a href="tel:<?= htmlspecialchars($joynestPhoneLink) ?>"><?= htmlspecialchars($joynestPhoneDisplay) ?></a>
                </div>
              </div>
              <div class="footer-contact-item">
                <i class="fas fa-location-dot"></i>
                <div>
                  <strong style="color:var(--shell-text);">Service Focus</strong>
                  <span>Local communities and modern housing around Dar es Salaam and beyond.</span>
                </div>
              </div>
            </div>
            <div class="footer-social">
              <a href="mailto:<?= htmlspecialchars($joynestEmail) ?>" aria-label="Email"><i class="fas fa-envelope"></i></a>
              <a href="tel:<?= htmlspecialchars($joynestPhoneLink) ?>" aria-label="Call"><i class="fas fa-phone"></i></a>
              <a href="https://wa.me/255625605067" target="_blank" aria-label="WhatsApp"><i class="fab fa-whatsapp"></i></a>
              <a href="map.php" aria-label="Map"><i class="fas fa-map-location-dot"></i></a>
            </div>
          </div>
        </section>
      </div>

      <div class="footer-bottom-line">
        <span>&copy; <?= date('Y') ?> JoyNest. Find your happy home.</span>
        <span>Local houses. Modern homes. Faster access without barriers or intermediaries.</span>
      </div>
    </footer>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
  function updateSidebarButtonState(isOpen) {
    document.querySelectorAll('.menu-toggle').forEach((button) => {
      button.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    });
  }

  function toggleSidebar() {
    const sidebar = document.getElementById('sidebar');
    const scrim = document.getElementById('sidebarScrim');
    let isOpen = false;
    if (sidebar) {
      sidebar.classList.toggle('active');
      isOpen = sidebar.classList.contains('active');
    }
    if (scrim) {
      scrim.classList.toggle('active');
    }
    updateSidebarButtonState(isOpen);
  }

  function closeSidebar() {
    const sidebar = document.getElementById('sidebar');
    const scrim = document.getElementById('sidebarScrim');
    if (sidebar) {
      sidebar.classList.remove('active');
    }
    if (scrim) {
      scrim.classList.remove('active');
    }
    updateSidebarButtonState(false);
  }

  function applySidebarState(collapsed) {
    const icon = document.getElementById('sidebarCollapseIcon');
    document.body.classList.toggle('sidebar-collapsed', collapsed && window.innerWidth > 991);
    localStorage.setItem('sidebarCollapsed', collapsed ? 'true' : 'false');
    if (icon) {
      icon.classList.toggle('fa-panel-left', !collapsed);
      icon.classList.toggle('fa-panel-right', collapsed);
    }
  }

  function toggleDesktopSidebar() {
    const next = !document.body.classList.contains('sidebar-collapsed');
    applySidebarState(next);
  }

  function toggleSidebarMenu() {
    if (window.innerWidth <= 991) {
      toggleSidebar();
      return;
    }
    toggleDesktopSidebar();
  }

  function toggleAccountMenu() {
    const button = document.getElementById('accountMenuButton');
    const dropdown = document.getElementById('accountDropdown');
    if (!button || !dropdown) {
      return;
    }
    const open = dropdown.classList.toggle('open');
    button.setAttribute('aria-expanded', open ? 'true' : 'false');
  }

  const toggle = document.getElementById('darkModeToggle');
  const icon = document.getElementById('darkModeIcon');

  function applyDarkMode(state) {
    document.body.classList.toggle('dark-mode', state);
    localStorage.setItem('darkMode', state ? 'true' : 'false');
    if (icon) {
      icon.classList.toggle('fa-sun', state);
      icon.classList.toggle('fa-moon', !state);
    }
  }

  applyDarkMode(localStorage.getItem('darkMode') === 'true');
  applySidebarState(localStorage.getItem('sidebarCollapsed') === 'true');

  window.addEventListener('resize', () => {
    applySidebarState(localStorage.getItem('sidebarCollapsed') === 'true');
    if (window.innerWidth > 991) {
      closeSidebar();
    }
  });

  updateSidebarButtonState(false);

  document.addEventListener('click', function (event) {
    const menu = document.querySelector('.account-menu');
    const dropdown = document.getElementById('accountDropdown');
    const button = document.getElementById('accountMenuButton');
    if (!menu || !dropdown || !button) {
      return;
    }
    if (!menu.contains(event.target)) {
      dropdown.classList.remove('open');
      button.setAttribute('aria-expanded', 'false');
    }
  });

  document.querySelectorAll('#sidebar a').forEach(link => {
    link.addEventListener('click', () => {
      if (window.innerWidth <= 991) {
        closeSidebar();
      }
    });
  });

  if (toggle) {
    toggle.addEventListener('click', function () {
      applyDarkMode(!document.body.classList.contains('dark-mode'));
    });
  }

</script>
</body>
</html>









