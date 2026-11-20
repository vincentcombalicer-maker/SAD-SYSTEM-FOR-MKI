<?php
require_once 'config.php';
require_once 'functions.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Metro Kitchen Innovations Inc. | Top Tokyo Grocers</title>
  <style>
    :root {
      --page: #f6faf7; --surface: #ffffff; --ink: #25322d; --muted: #89938e;
      --line: #e8eeeb; --deep-green: #082c20; --green: #1b8b6a;
      --green-soft: #e5f4ee; --yellow: #dcae48; --yellow-soft: #fbf2dc;
      --purple: #8b7aa4; --purple-soft: #f0ebf6; --shadow: 0 16px 32px rgba(24, 55, 44, 0.08);
      --radius: 16px;
    }
    * { box-sizing: border-box; }
    html { scroll-behavior: smooth; }
    body { margin: 0; min-height: 100vh; background: var(--page); color: var(--ink); font-family: Arial, Helvetica, sans-serif; -webkit-font-smoothing: antialiased; }
    a { color: inherit; text-decoration: none; }
    .topbar { height: 116px; display: flex; align-items: center; gap: 42px; padding: 0 7%; background: var(--surface); border-bottom: 1px solid #f2f5f3; }
    .brand { display: flex; flex-direction: column; justify-content: center; min-width: 160px; }
    .brand-logo { height: 60px; width: auto; object-fit: contain; object-position: left; }
    .brand-subtitle { margin-top: 5px; color: #89938e; font-size: 7px; letter-spacing: 0.2px; }
    .site-heading { border-left: 1px solid var(--line); padding-left: 22px; display: flex; flex-direction: column; justify-content: center; }
    .site-logo { height: 54px; width: auto; object-fit: contain; object-position: left; }
    .site-heading span { display: block; margin-top: 5px; color: #a1aaa5; font-size: 8px; letter-spacing: 0.2px; }
    .continue { margin-left: auto; color: #a0aaa5; font-size: 7px; letter-spacing: 0.1px; }
    .status-dot { display: inline-block; width: 5px; height: 5px; margin-right: 5px; border-radius: 50%; background: #218d6d; vertical-align: 1px; }
    main { max-width: 1000px; margin: 0 auto; padding: 68px 7% 76px; }
    .eyebrow { margin: 0 0 12px; color: #4d9b7e; font-size: 8px; font-weight: 700; letter-spacing: 0.6px; }
    h1 { max-width: 600px; margin: 0; color: #27332e; font-size: clamp(32px, 5vw, 45px); font-weight: 400; line-height: 1.08; letter-spacing: -1.7px; text-transform: uppercase; }
    .intro { max-width: 520px; margin: 14px 0 46px; color: #89938e; font-size: 12px; line-height: 1.55; }
    .portal-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 18px; }
    .portal-card { min-height: 165px; display: flex; flex-direction: column; padding: 16px 16px 14px; background: var(--surface); border: 1px solid #eaf0ed; border-radius: var(--radius); box-shadow: var(--shadow); transition: transform 180ms ease, box-shadow 180ms ease; }
    .portal-card:hover { transform: translateY(-4px); box-shadow: 0 20px 38px rgba(24, 55, 44, 0.13); }
    .card-top, .card-link { display: flex; align-items: center; justify-content: space-between; }
    .icon { width: 28px; height: 28px; display: grid; place-items: center; border-radius: 9px; }
    .icon svg { width: 15px; height: 15px; }
    .customers .icon { background: var(--green-soft); color: var(--green); }
    .partners .icon { background: var(--yellow-soft); color: var(--yellow); }
    .admin .icon { background: var(--purple-soft); color: var(--purple); }
    .card-code { color: #9aa49f; font-size: 7px; font-weight: 700; }
    .card-title { margin: 18px 0 7px; color: #35413c; font-size: 13px; font-weight: 400; }
    .card-description { max-width: 185px; margin: 0; color: #919b96; font-size: 9px; line-height: 1.45; }
    .card-link { margin-top: auto; color: #6e9890; font-size: 8px; }
    .partners .card-link { color: #b99c5d; }
    .admin .card-link { color: #9a8ea8; }
    .arrow { width: 19px; height: 19px; display: grid; place-items: center; border-radius: 50%; font-size: 13px; line-height: 1; }
    .customers .arrow { background: var(--green-soft); color: var(--green); }
    .partners .arrow { background: var(--yellow-soft); color: var(--yellow); }
    .admin .arrow { background: var(--purple-soft); color: var(--purple); }
    footer { padding: 22px 7% 19px; color: #b8c8c0; background: var(--deep-green); }
    .footer-inner { max-width: 1000px; margin: 0 auto; }
    .footer-top { display: flex; justify-content: space-between; align-items: center; padding-bottom: 24px; border-bottom: 1px solid rgba(202, 227, 215, 0.12); font-size: 8px; }
    .footer-brand { color: #d4e3dc; }
    .footer-brand span { margin-left: 13px; color: #68877a; }
    .footer-nav { display: flex; gap: 24px; color: #a4bcb0; }
    .footer-nav a:hover { color: #fff; }
    .copyright { margin: 18px 0 0; color: #6c8b7f; font-size: 7px; }
  </style>
</head>
<body>
  <header class="topbar">
    <a class="brand" href="index.php">
      <img src="pictures and logo/mkilogo.jpg" alt="MKI" class="brand-logo">
      <span class="brand-subtitle">Metro Kitchen Innovations Inc.</span>
    </a>
    <div class="site-heading">
      <img src="pictures and logo/toptokyologo.png" alt="Top Tokyo Grocers" class="site-logo">
      <span>Bringing Japan's Best Closer To You</span>
    </div>
    <div class="continue"><span class="status-dot"></span>Choose a service to continue</div>
  </header>

  <main>
    <p class="eyebrow">MKI DIGITAL SERVICES</p>
    <h1>Welcome to Metro Kitchen Innovations</h1>
    <p class="intro">Your gateway to Top Tokyo Grocers' customer, business, and administrative services.</p>

    <section class="portal-grid" aria-label="Service portals">
      <a class="portal-card customers" href="b2c.php">
        <div class="card-top">
          <span class="icon">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M4 10h16l-1 10H5L4 10Z"/><path d="m6 10 3-5h6l3 5M8 14h.01M12 14h.01M16 14h.01"/></svg>
          </span>
          <span class="card-code">B2C</span>
        </div>
        <h2 class="card-title">For Customers</h2>
        <p class="card-description">Shop and explore products for your everyday grocery needs.</p>
        <span class="card-link">Enter portal <span class="arrow">→</span></span>
      </a>

      <a class="portal-card partners" href="b2b.php">
        <div class="card-top">
          <span class="icon">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M4 10h16v10H4zM3 10l2-5h14l2 5M8 10v10M16 10v10M8 15h8"/></svg>
          </span>
          <span class="card-code">B2B</span>
        </div>
        <h2 class="card-title">For Business Partners</h2>
        <p class="card-description">Manage business orders, commissary products, and partner transactions.</p>
        <span class="card-link">Enter portal <span class="arrow">→</span></span>
      </a>

      <a class="portal-card admin" href="admin.php">
        <div class="card-top">
          <span class="icon">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3 20 6v5c0 5-3.3 8.5-8 10-4.7-1.5-8-5-8-10V6l8-3Z"/><path d="m9 12 2 2 4-4"/></svg>
          </span>
          <span class="card-code">ADMIN</span>
        </div>
        <h2 class="card-title">Administration Portal</h2>
        <p class="card-description">Manage products, orders, inventory, users, and system operations.</p>
        <span class="card-link">Enter portal <span class="arrow">→</span></span>
      </a>
    </section>
  </main>

  <footer>
    <div class="footer-inner">
      <div class="footer-top">
        <div class="footer-brand">Metro Kitchen Innovations Inc. <span>|</span> <span>Top Tokyo Grocers</span></div>
        <nav class="footer-nav">
          <a href="about.php">About</a>
          <a href="contact.php">Contact</a>
          <a href="privacy-policy.php">Privacy Policy</a>
          <a href="terms.php">Terms &amp; Conditions</a>
        </nav>
      </div>
      <p class="copyright">© 2026 Metro Kitchen Innovations Inc. All Rights Reserved.</p>
    </div>
  </footer>
</body>
</html>