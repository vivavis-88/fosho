(function () {
  const root = document.documentElement;
  const savedTheme = localStorage.getItem('memolog_theme') || 'dark';
  const savedDevice = localStorage.getItem('memolog_device') || 'pc';
  const savedLang = localStorage.getItem('memolog_lang') || 'en';
  root.setAttribute('data-theme', savedTheme);
  root.setAttribute('data-device', savedDevice);
  root.setAttribute('data-lang', savedLang);

  const I18N_FIL = {
    'Overview': 'Buod',
    'Deliveries': 'Mga Hatid',
    'My Deliveries': 'Aking mga Hatid',
    'Riders': 'Mga Rider',
    'Riders & Applications': 'Mga Rider at Aplikasyon',
    'Customers': 'Mga Customer',
    'Reports': 'Mga Ulat',
    'Reports & Earnings': 'Mga Ulat at Kita',
    'My Earnings': 'Aking Kita',
    'My Earnings & Quota': 'Aking Kita at Quota',
    'Settings': 'Mga Setting',
    'Operations Settings': 'Mga Setting ng Operasyon',
    'Account': 'Account',
    'My Account': 'Aking Account',
    'Manage your profile details and passkeys': 'Pamahalaan ang iyong profile at mga passkey',
    'Sign Out': 'Mag-logout',
    'Collapse': 'Itago',
    'Close': 'Isara',
    'Mobile': 'Mobile',
    'Tablet': 'Tablet',
    'PC': 'PC',
    'Sign In': 'Mag-sign In',
    'Apply': 'Mag-apply',
    'Apply as a Rider': 'Mag-apply bilang Rider',
    'Submit Application': 'Ipasa ang Aplikasyon',
    'Show Info': 'Ipakita',
    'Email Address': 'Email Address',
    'Email or username': 'Email o username',
    'Email or username (optional)': 'Email o username (opsyonal)',
    'Email Address (Optional)': 'Email Address (Opsyonal)',
    'Login Email (Optional)': 'Login Email (Opsyonal)',
    'Gmail Address *': 'Gmail Address *',
    'Gmail Address (Optional)': 'Gmail Address (Opsyonal)',
    'Username': 'Username',
    'Username *': 'Username *',
    'Username (Optional)': 'Username (Opsyonal)',
    'No email': 'Walang email',
    'Password': 'Password',
    'Password *': 'Password *',
    'Confirm Password *': 'Kumpirmahin ang Password *',
    'Full Name': 'Buong Pangalan',
    'Full Name *': 'Buong Pangalan *',
    'Rider Code': 'Code ng Rider',
    'Mobile Number *': 'Numero ng Mobile *',
    'Contact Number *': 'Numero ng Kontak *',
    'License / ID Number *': 'Numero ng Lisensya / ID *',
    'Vehicle Type *': 'Uri ng Sasakyan *',
    'Use 6+ characters': 'Gumamit ng 6+ na karakter',
    'Enter your email and password to continue.': 'Ilagay ang iyong email at password upang magpatuloy.',
    'Enter your email or username and password to continue.': 'Ilagay ang iyong email o username at password upang magpatuloy.',
    'Enter your details below to apply.': 'Ilagay ang iyong mga detalye sa ibaba.',
    'Sign in another way': 'Mag-sign in sa ibang paraan',
    'Sign in with email code': 'Mag-sign in gamit ang email code',
    'Sign in with a passkey': 'Mag-sign in gamit ang passkey',
    'Sign In with Email Code': 'Mag-sign In gamit ang Email Code',
    'Sign In with a Passkey': 'Mag-sign In gamit ang Passkey',
    'Back to password sign-in': 'Bumalik sa password sign-in',
    'Back to Sign In': 'Bumalik sa Sign In',
    'Enter your email or username to receive a one-time 6-digit code.': 'Ilagay ang iyong email o username upang makatanggap ng 6-digit na code.',
    'Enter your email or username (optional), then continue with your saved passkey.': 'Ilagay ang iyong email o username (opsyonal), pagkatapos ay magpatuloy gamit ang iyong passkey.',
    'Continue with Passkey': 'Magpatuloy gamit ang Passkey',
    'Send Code': 'Ipadala ang Code',
    'Resend Code': 'Ipadala Muli ang Code',
    'Use another account': 'Gumamit ng ibang account',
    'Admin Verification': 'Beripikasyon ng Admin',
    'Enter the 6-digit code sent to': 'Ilagay ang 6-digit na code na ipinadala sa',
    '6-Digit Verification Code': '6-Digit na Verification Code',
    'Verify & Sign In': 'I-verify at Mag-sign In',
    'Administrator sign-in requires a 6-digit verification code sent to the configured Admin 2FA email.': 'Ang pag-sign in ng Administrator ay nangangailangan ng 6-digit na code na ipinadala sa nakatakdang Admin 2FA email.',
    'We will send a 6-digit sign-in code to the email address linked to your account.': 'Magpapadala kami ng 6-digit na sign-in code sa email address na nakakonekta sa iyong account.',
    'Use your device fingerprint, face recognition, or security key to sign in without typing a password.': 'Gamitin ang fingerprint, face recognition, o security key ng iyong device upang mag-sign in nang walang password.',
    'SMTP is in local log mode. Check storage/mail_log.txt for your 6-digit code.': 'Naka-local log mode ang SMTP. Tingnan ang storage/mail_log.txt para sa iyong 6-digit na code.',
    'Code Sent via Gmail': 'Naipadala sa Gmail',
    'Delivery Issue': 'May Problema sa Pagpapadala',
    'Local Log Mode': 'Local Log Mode',
    'Expires in': 'Mag-e-expire sa',
    'From': 'Mula sa',
    'To': 'Para sa',
    'Check your Gmail inbox (or Spam folder) for the 6-digit verification code.': 'Tingnan ang iyong Gmail inbox (o Spam folder) para sa 6-digit na verification code.',
    'Account Information': 'Impormasyon ng Account',
    'Email is optional for rider accounts. You can sign in using your email, username, or rider code.': 'Opsyonal ang email para sa mga rider account. Maaari kang mag-sign in gamit ang email, username, o rider code.',
    'Save Changes': 'I-save ang mga Pagbabago',
    'Passkeys': 'Mga Passkey',
    'Sign in faster using your device fingerprint, face ID, or security key.': 'Mas mabilis na mag-sign in gamit ang fingerprint, face ID, o security key ng iyong device.',
    'Registered': 'Nakarehistro',
    'Passkey Name (Optional)': 'Pangalan ng Passkey (Opsyonal)',
    'Add Passkey': 'Magdagdag ng Passkey',
    'No passkeys registered yet. Add one above to enable passwordless sign-in.': 'Wala pang nakarehistrong passkey. Magdagdag sa itaas para sa passwordless na sign-in.',
    'Added': 'Idinagdag',
    'Last used': 'Huling ginamit',
    'Remove': 'Alisin',
    'Admin 2FA codes are sent to': 'Ang mga Admin 2FA code ay ipinapadala sa',
    'configured via ADMIN_2FA_EMAIL in config/app.php': 'nakatakda sa ADMIN_2FA_EMAIL sa config/app.php',
    'Want to become a rider?': 'Gusto mo bang maging rider?',
    'Apply and get notified on Gmail.': 'Mag-apply at makatanggap ng abiso sa Gmail.',
    'Track deliveries, verify items, and monitor your daily quota in one clean workspace.': 'Subaybayan ang mga hatid, i-verify ang mga item, at tingnan ang iyong pang-araw-araw na quota.',
    'Apply with your Gmail. Once approved, you can verify deliveries and track your daily quota.': 'Mag-apply gamit ang iyong Gmail. Kapag naaprubahan, maaari ka nang mag-verify ng mga hatid at subaybayan ang iyong quota.',
    'RATE / DROP': 'BAYAD / HATID',
    'DAILY QUOTA': 'QUOTA / ARAW',
    'QUICK DEMO LOGIN': 'MABILISANG DEMO LOGIN',
    'Fill out your rider details': 'Punan ang iyong mga detalye',
    'Get approved via Gmail': 'Maaprubahan sa pamamagitan ng Gmail',
    'Verify items and hit your quota': 'I-verify ang mga item at abutin ang quota',
    'Fill Date Today': 'Punan Petsa Ngayon',
    'Filter': 'Salain',
    'Reset': 'I-reset',
    'Clear': 'Burahin',
    'Cancel': 'Kanselahin',
    'Confirm': 'Kumpirmahin',
    'Delivery History': 'Kasaysayan ng Hatid',
    'Date & Time': 'Petsa at Oras',
    'Status': 'Katayuan',
    'Updated By': 'In-update ni',
    'Note': 'Tala',
    'No updates yet.': 'Wala pang mga update.',
    'Operations & verification summary': 'Buod ng operasyon at beripikasyon',
    'Your assigned deliveries & verified earnings': 'Mga nakatalagang hatid at kinita',
    'Manage parcels, rider assignments, and proof verification': 'Pamahalaan ang mga parsela at rider',
    'Update assigned deliveries and submit proof': 'I-update ang mga hatid at i-verify ang item',
    'Track your daily quota and verified delivery payouts': 'Subaybayan ang iyong quota at kinita',
    'Review rider applications, send Gmail approval notices, and manage accounts': 'Suriin ang mga aplikasyon ng rider at pamahalaan ang mga account',
    'Configure per-delivery payout rate, daily rider quota, and Gmail notifications': 'Itakda ang bayad kada hatid, pang-araw-araw na quota, at Gmail',
    'Order Notebook': 'Talaan ng Order',
    'Find Stores': 'Maghanap ng Tindahan',
    'Customer Orders': 'Mga Order ng Customer',
    'Stores': 'Mga Tindahan',
    'New Order': 'Bagong Order',
    'My Orders': 'Aking mga Order',
    'Profile & Addresses': 'Profile at mga Address',
    'Create Customer Account': 'Gumawa ng Customer Account',
    'Customer Sign Up': 'Mag-sign Up bilang Customer',
    'Need something bought or delivered?': 'May ipapabili o ipapahatid ka ba?',
    'Place a New Order': 'Mag-order Ngayon',
    'My Orders & Receipts': 'Aking mga Order at Resibo',
    'Manage Profile': 'Ayusin ang Profile',
    'Completed & Past Orders': 'Mga Natapos at Nakaraang Order',
    'Smart Rider Workspace': 'Smart Rider Workspace',
    'Order notebook, organized shopping tasks, expenses, and customer handoff': 'Talaan ng order, pamimili, gastos, at pag-abot sa customer',
    'Active Orders': 'Mga Aktibong Order',
    'Needs Attention': 'Kailangan ng Pansin',
    'Completed': 'Tapos na',
    '+ New Order': '+ Bagong Order',
    'New Customer Order': 'Bagong Order ng Customer',
    'Write the customer request naturally. MEMOLOG keeps the original note and helps organize the items.': 'Isulat nang natural ang hiling ng customer. Itinatago ng MEMOLOG ang orihinal na tala at tinutulungang ayusin ang mga item.',
    'Customer Request / Order Note *': 'Hiling ng Customer / Tala ng Order *',
    'Organize Note': 'Ayusin ang Tala',
    '+ Add Item Manually': '+ Magdagdag ng Item',
    'Suggested Items (Review & Edit)': 'Mga Mungkahi na Item (Suriin at I-edit)',
    'Quantities left blank were not specified in the note.': 'Ang mga walang bilang ay hindi nabanggit sa tala.',
    'Existing Customer (Optional)': 'Dating Customer (Opsyonal)',
    'Customer Name *': 'Pangalan ng Customer *',
    'Contact Number (Optional)': 'Numero ng Kontak (Opsyonal)',
    'Delivery Destination / Address *': 'Address ng Paghahatid *',
    'Pin Destination on Map (Optional)': 'Ituro sa Mapa (Opsyonal)',
    'Use Current Location': 'Gamitin ang Lokasyon Ko',
    'Additional Instructions (Optional)': 'Karagdagang Tagubilin (Opsyonal)',
    'Save Order to Notebook': 'I-save ang Order',
    'Save as Draft': 'I-save bilang Draft',
    'My Customer Order Notebook': 'Aking Talaan ng mga Order',
    'Search Orders': 'Maghanap ng Order',
    'Progress Stage': 'Yugto ng Order',
    'Original Customer Request': 'Orihinal na Hiling ng Customer',
    'Shopping Stops & Collection': 'Mga Tindahan at Pamimili',
    'Organized Items & Custom Tasks': 'Mga Ayos na Item at Gawain',
    'Rider Notes & Updates': 'Mga Tala at Update ng Rider',
    'Expenses & Financial Separation': 'Mga Gastos at Hiwalay na Kita',
    'Delivery & Customer Handoff': 'Paghahatid at Pag-abot sa Customer',
    'Order Activity History': 'Kasaysayan ng Aktibidad ng Order',
    'Mark Arrived': 'Nakarating Na',
    'Check In via GPS': 'Mag-check In gamit ang GPS',
    'Confirm Stop Collection': 'Kumpirmahin ang Pagkuha',
    'Add Note': 'Magdagdag ng Tala',
    '+ Record Expense': '+ Magtala ng Gastos',
    'Start Delivery (Out for Delivery)': 'Simulan ang Paghahatid',
    'Confirm Customer Handoff': 'Kumpirmahin ang Pag-abot',
    'Find Stores & Markets': 'Maghanap ng Tindahan at Palengke',
    'Establishments & Catalogs': 'Mga Tindahan at Katalogo',
    'Location & Store Search': 'Lokasyon at Paghahanap ng Tindahan',
    'Use My Location': 'Gamitin ang Lokasyon Ko',
    '+ Add Store Manually': '+ Magdagdag ng Tindahan',
    'Nearby Establishments Map': 'Mapa ng mga Kalapit na Tindahan',
    'Saved Establishments': 'Mga Nakasave na Tindahan',
    'Product Listing': 'Listahan ng mga Produkto',
    'Link Store to Order': 'Ikonekta sa Order',
    'Open Order Notebook': 'Buksan ang Talaan ng Order',
    'Customer Orders Oversight': 'Pagsubaybay sa mga Order ng Customer',
    'Recent Smart Rider Orders': 'Mga Bagong Order ng Rider',
    'View All Orders': 'Tingnan Lahat ng Order',
    'Errand Expenses & Purchase Separation': 'Mga Gastos sa Pamimili at Hiwalay na Kita',
    'Total Orders': 'Kabuuang Order',
    'Delivered': 'Naihatid Na',
    'Customer Registry': 'Listahan ng Customer',
    'Search': 'Hanapin',
    'Scan Nearby': 'Maghanap sa Paligid',
    'Locate': 'Hanapin',
    'My Orders': 'Aking mga Order',
    'Rider Workspace': 'Workspace ng Rider',
    'Manage customer orders, find stores, and record quick updates': 'Pamahalaan ang mga order, maghanap ng tindahan, at magtala ng mabilisang update',
    'Today\'s Quota': 'Quota Ngayon',
    'Today': 'Ngayon',
    'Active': 'Aktibo',
    'Open My Orders': 'Buksan ang Mga Order',
    'Quick Notes / New Order': 'Mabilisang Tala / Bagong Order',
    '+ New Customer Order': '+ Bagong Order ng Customer',
    'Active Customer Orders': 'Mga Aktibong Order ng Customer',
    'Open': 'Buksan',
    'Assigned Deliveries & Verified Earnings': 'Mga Nakatalagang Hatid at Kinita',
    'Original Customer Order Note *': 'Orihinal na Tala ng Order *',
    'Contact Number (When Available)': 'Numero ng Kontak (Kung Meron)',
    'Use Saved Customer Address (Optional)': 'Gamitin ang Nakasave na Address (Opsyonal)',
    'Customer Delivery Location': 'Lokasyon ng Paghahatid sa Customer',
    'Search Customer Address': 'Hanapin ang Address ng Customer',
    'Search Address': 'Hanapin ang Address',
    'Delivery Address (Formatted or Manual) *': 'Address ng Paghahatid *',
    'House No., Landmark, or Directions (Optional)': 'Numero ng Bahay, Palatandaan, o Direksyon',
    'Additional Delivery Instructions (Optional)': 'Karagdagang Tagubilin sa Paghahatid',
    'Show / Refine Pin on Map': 'Ipakita / Ayusin ang Pin sa Mapa',
    'Also save address to customer profile': 'I-save din ang address sa profile ng customer',
    'My Customer Orders': 'Aking mga Order ng Customer',
    'Order Progress': 'Progreso ng Order',
    'Customer & Order Summary': 'Buod ng Customer at Order',
    'Delivery Destination': 'Lokasyon ng Paghahatid',
    'Shopping Items & Selected Establishments': 'Mga Item at Napiling Tindahan',
    'Additional Rider Notes': 'Mga Karagdagang Tala ng Rider',
    'Expenses': 'Mga Gastos',
    'Delivery Progress & Confirmation': 'Progreso at Kumpirmasyon ng Paghahatid',
    'Confirm All Collected': 'Kumpirmahing Nakuha Lahat',
    'Partial / Unavailable / Receipt': 'Bahagi / Walang Stock / Resibo',
    'Search Establishments & Products': 'Maghanap ng Tindahan at Produkto',
    'Search Nearby Branches': 'Hanapin ang mga Kalapit na Branch',
    'Matching Establishments': 'Mga Katugmang Tindahan',
    'Matching Catalog Products': 'Mga Katugmang Produkto',
    'Select for Order': 'Piliin para sa Order',
    'Supporting Map': 'Suportang Mapa',
    'Product Catalog': 'Katalogo ng Produkto',
    'Rate, Daily Quota & Address Privacy Policy': 'Bayad, Quota at Patakaran sa Privacy ng Address',
    'Address Privacy Safeguards': 'Mga Proteksyon sa Privacy ng Address',
    'Apply Retention Policy to Completed Orders': 'Ipatupad ang Patakaran sa Privacy sa mga Natapos na Order',
    'Service Area': 'Lugar ng Operasyon',
    'Change Operating City': 'Palitan ang Lungsod',
    'New Order / Quick Notes': 'Bagong Order / Mabilisang Tala',
    'Use Rider GPS': 'Gamitin ang GPS ng Rider',
    'Show Map': 'Ipakita ang Mapa',
    'Search Branches': 'Hanapin ang mga Branch',
    'Local Directory': 'Lokal na Direktoryo',
    'Nearby Mapped Branches': 'Mga Kalapit na Branch sa Mapa',
    'Attach Store Stop': 'Ikonekta ang Tindahan',
    'Operating Service Area (Location Search Restriction)': 'Lugar ng Operasyon (Limitasyon ng Paghahanap)',
    'Save Service Area': 'I-save ang Lugar ng Operasyon',
    'Customer Delivery Address (Search or Type Manually) *': 'Address ng Paghahatid (Hanapin o I-type) *',
    'Map Pin': 'Pin sa Mapa',
    'Delivery Confirmation & Expenses': 'Kumpirmasyon ng Hatid at Gastos',
    'Today\'s Quota, Deliveries & Earnings': 'Quota, Mga Hatid, at Kita Ngayon',
    'Inbox': 'Inbox',
    'All': 'Lahat',
    'Unread': 'Hindi pa Nababasa',
    'Archived': 'Naka-archive',
    'My Availability': 'Aking Availability',
    'Personal Profile': 'Personal na Profile',
    'Saved Addresses': 'Mga Nakasave na Address',
    'Security & Recovery': 'Seguridad at Pagbawi',
    '+ Add New Address': '+ Magdagdag ng Address'
  };

  const I18N_HTML_EN = {
    login_hero: 'Audit every parcel.<br><span>Verify every peso.</span>',
    reg_hero: 'Join the fleet.<br><span>Earn per drop.</span>',
    admin2fa_hero: 'Verify your access.<br><span>Protect operations.</span>',
    emailcode_hero: 'One-time code.<br><span>No password needed.</span>',
    passkey_hero: 'Instant sign-in.<br><span>Built-in security.</span>'
  };

  const I18N_HTML_FIL = {
    login_hero: 'Suriin ang bawat parsela.<br><span>Tiyakin ang bawat kita.</span>',
    reg_hero: 'Sumali sa fleet.<br><span>Kumita kada hatid.</span>',
    admin2fa_hero: 'I-verify ang access.<br><span>Protektahan ang operasyon.</span>',
    emailcode_hero: 'Isang beses na code.<br><span>Walang kailangang password.</span>',
    passkey_hero: 'Mabilis na sign-in.<br><span>Ligtas na seguridad.</span>'
  };

  document.addEventListener('DOMContentLoaded', function () {
    const loader = document.getElementById('pageLoader');
    const loaderStatus = document.getElementById('loaderStatus');
    let isSubmittingWithLoader = false;

    function runActionLoader(statusText, doneCallback) {
      if (!loader) {
        doneCallback();
        return;
      }
      const lang = root.getAttribute('data-lang') || 'en';
      const processingLabel = lang === 'fil' ? 'Pinoproseso...' : (statusText || 'Processing...');
      const doneLabel = lang === 'fil' ? 'Tapos na' : 'Confirmed';

      loader.classList.remove('is-done', 'is-hidden');
      if (loaderStatus) loaderStatus.textContent = processingLabel;

      const reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
      const spinMs = reduced ? 80 : 380;
      const checkMs = reduced ? 120 : 420;

      setTimeout(function () {
        loader.classList.add('is-done');
        if (loaderStatus) loaderStatus.textContent = doneLabel;
        setTimeout(function () {
          doneCallback();
        }, checkMs);
      }, spinMs);
    }

    // Instant Language Switcher (English / Filipino)
    const langBtns = document.querySelectorAll('[data-set-lang]');
    function applyLanguage(lang) {
      root.setAttribute('data-lang', lang);
      localStorage.setItem('memolog_lang', lang);

      langBtns.forEach(function (btn) {
        btn.classList.toggle('on', btn.getAttribute('data-set-lang') === lang);
      });
      document.querySelectorAll('[data-pref-val="lang"]').forEach(function (el) {
        el.textContent = lang === 'fil' ? 'Filipino' : 'English';
      });

      document.querySelectorAll('[data-i18n-text]').forEach(function (el) {
        const enText = el.getAttribute('data-i18n-text');
        if (!enText) return;
        el.textContent = (lang === 'fil' && I18N_FIL[enText]) ? I18N_FIL[enText] : enText;
      });

      document.querySelectorAll('[data-i18n-html]').forEach(function (el) {
        const key = el.getAttribute('data-i18n-html');
        if (!key) return;
        if (lang === 'fil' && I18N_HTML_FIL[key]) {
          el.innerHTML = I18N_HTML_FIL[key];
        } else if (I18N_HTML_EN[key]) {
          el.innerHTML = I18N_HTML_EN[key];
        }
      });
    }

    applyLanguage(savedLang);
    langBtns.forEach(function (btn) {
      btn.addEventListener('click', function () {
        applyLanguage(btn.getAttribute('data-set-lang') || 'en');
      });
    });

    // Device mode switcher (Mobile / Tablet / PC)
    const deviceBtns = document.querySelectorAll('[data-set-device]');
    function syncDeviceButtons(device) {
      deviceBtns.forEach(function (btn) {
        btn.classList.toggle('on', btn.getAttribute('data-set-device') === device);
      });
      const labels = { pc: 'PC', tablet: 'Tablet', mobile: 'Mobile' };
      document.querySelectorAll('[data-pref-val="device"]').forEach(function (el) {
        el.textContent = labels[device] || 'PC';
      });
    }
    syncDeviceButtons(savedDevice);
    deviceBtns.forEach(function (btn) {
      btn.addEventListener('click', function () {
        const d = btn.getAttribute('data-set-device');
        root.setAttribute('data-device', d);
        localStorage.setItem('memolog_device', d);
        syncDeviceButtons(d);
      });
    });

    // Theme switcher
    const themeBtns = document.querySelectorAll('[data-set-theme]');
    function syncThemeButtons(theme) {
      themeBtns.forEach(function (btn) {
        btn.classList.toggle('on', btn.getAttribute('data-set-theme') === theme);
      });
      const labels = { dark: 'Dark', light: 'Light', sand: 'Sand' };
      document.querySelectorAll('[data-pref-val="theme"]').forEach(function (el) {
        el.textContent = labels[theme] || 'Dark';
      });
    }
    syncThemeButtons(savedTheme);
    themeBtns.forEach(function (btn) {
      btn.addEventListener('click', function () {
        const t = btn.getAttribute('data-set-theme');
        root.setAttribute('data-theme', t);
        localStorage.setItem('memolog_theme', t);
        syncThemeButtons(t);
      });
    });

    // Form Examples & "e.g." Hints Switch (Statically OFF by default; user turns on in Settings)
    const EXAMPLE_RE = /(\be\.g\.|\bexample\s*:|\bfor example\b)/i;
    function applyExamplesToRoot(scope, showExamples) {
      if (!scope || !scope.querySelectorAll) return;
      scope.querySelectorAll('input[placeholder], textarea[placeholder], input[data-example-placeholder], textarea[data-example-placeholder]').forEach(function (el) {
        const currentPh = el.getAttribute('placeholder') || '';
        if (!el.dataset.examplePlaceholder && EXAMPLE_RE.test(currentPh)) {
          el.dataset.examplePlaceholder = currentPh;
        }
        if (el.dataset.examplePlaceholder) {
          el.setAttribute('placeholder', showExamples ? el.dataset.examplePlaceholder : '');
        }
      });
    }

    function applyShowExamples(show) {
      const enabled = !!show;
      root.setAttribute('data-show-examples', enabled ? '1' : '0');
      localStorage.setItem('memolog_show_examples', enabled ? '1' : '0');
      document.querySelectorAll('[data-toggle-examples]').forEach(function (chk) {
        chk.checked = enabled;
      });
      applyExamplesToRoot(document, enabled);
    }

    const savedShowExamples = localStorage.getItem('memolog_show_examples') === '1';
    applyShowExamples(savedShowExamples);

    document.querySelectorAll('[data-toggle-examples]').forEach(function (chk) {
      chk.addEventListener('change', function () {
        applyShowExamples(chk.checked);
      });
    });

    // Ensure dynamically added form inputs also respect Form Examples setting
    if (typeof MutationObserver !== 'undefined' && document.body) {
      new MutationObserver(function (muts) {
        const show = root.getAttribute('data-show-examples') === '1';
        if (show) return;
        muts.forEach(function (m) {
          m.addedNodes.forEach(function (node) {
            if (node && node.nodeType === 1) {
              applyExamplesToRoot(node, false);
            }
          });
        });
      }).observe(document.body, { childList: true, subtree: true });
    }

    // Sidebar collapse
    const shell = document.getElementById('appShell');
    const toggleBtn = document.getElementById('toggleSidebar');
    if (shell && localStorage.getItem('memolog_side_collapsed') === '1') {
      shell.classList.add('c');
    }
    if (shell && toggleBtn) {
      toggleBtn.addEventListener('click', function () {
        shell.classList.toggle('c');
        localStorage.setItem('memolog_side_collapsed', shell.classList.contains('c') ? '1' : '0');
      });
    }

    // Animated quota progress bars
    document.querySelectorAll('.quota-fill[data-progress]').forEach(function (bar) {
      const target = Math.min(100, Math.max(0, parseInt(bar.getAttribute('data-progress'), 10) || 0));
      requestAnimationFrame(function () {
        setTimeout(function () {
          bar.style.width = target + '%';
        }, 80);
      });
    });

    // Smooth numeric stat count-up
    const prefersReduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (!prefersReduced) {
      document.querySelectorAll('[data-count-to]').forEach(function (el) {
        const target = parseInt(el.getAttribute('data-count-to'), 10);
        if (isNaN(target) || target <= 0) return;
        const duration = 500;
        const start = performance.now();
        function step(now) {
          const progress = Math.min(1, (now - start) / duration);
          const eased = 1 - Math.pow(1 - progress, 3);
          el.textContent = String(Math.round(target * eased));
          if (progress < 1) requestAnimationFrame(step);
        }
        requestAnimationFrame(step);
      });
    }

    // "Fill Date Today" buttons
    function getLocalTodayISO() {
      const now = new Date();
      const y = now.getFullYear();
      const m = String(now.getMonth() + 1).padStart(2, '0');
      const d = String(now.getDate()).padStart(2, '0');
      return y + '-' + m + '-' + d;
    }

    document.querySelectorAll('[data-fill-today]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        const form = btn.closest('form') || document;
        const today = getLocalTodayISO();
        form.querySelectorAll('input[type="date"]').forEach(function (input) {
          input.value = today;
          input.classList.remove('date-pulsed');
          void input.offsetWidth;
          input.classList.add('date-pulsed');
        });
        const span = btn.querySelector('span');
        if (span) {
          const prev = span.textContent;
          span.textContent = (root.getAttribute('data-lang') === 'fil') ? 'Napunan na!' : 'Filled!';
          setTimeout(function () { span.textContent = prev; }, 1000);
        }
      });
    });

    // Toggle auth overview panel (smooth close / reopen)
    const authSplit = document.querySelector('.auth-split');
    if (authSplit) {
      if (localStorage.getItem('memolog_auth_aside_hidden') === '1') {
        authSplit.classList.add('aside-hidden');
      }
      document.querySelectorAll('[data-toggle-aside]').forEach(function (btn) {
        btn.addEventListener('click', function () {
          const isHidden = authSplit.classList.toggle('aside-hidden');
          localStorage.setItem('memolog_auth_aside_hidden', isHidden ? '1' : '0');
        });
      });
    }

    // Interactive vehicle selector cards
    document.querySelectorAll('.vehicle-tile input[type="radio"]').forEach(function (radio) {
      radio.addEventListener('change', function () {
        document.querySelectorAll('.vehicle-tile').forEach(function (tile) {
          tile.classList.remove('selected');
        });
        const parent = radio.closest('.vehicle-tile');
        if (parent) parent.classList.add('selected');
      });
    });

    // Password show/hide toggle
    document.querySelectorAll('[data-toggle-pw]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        const input = document.getElementById(btn.getAttribute('data-toggle-pw'));
        if (!input) return;
        const isHidden = input.type === 'password';
        input.type = isHidden ? 'text' : 'password';
        btn.textContent = isHidden ? 'Hide' : 'Show';
      });
    });

    // Live password strength meter
    const pwInput = document.querySelector('[data-pw-strength]');
    const pwBar = document.getElementById('pwStrengthBar');
    const pwText = document.getElementById('pwStrengthText');
    if (pwInput && pwBar && pwText) {
      pwInput.addEventListener('input', function () {
        const v = pwInput.value;
        let score = 0;
        if (v.length >= 6) score++;
        if (v.length >= 10) score++;
        if (/[A-Z]/.test(v) && /[a-z]/.test(v)) score++;
        if (/[0-9]/.test(v) || /[^A-Za-z0-9]/.test(v)) score++;

        const levels = [
          { w: '0%', c: 'transparent', t: 'Use 6+ characters' },
          { w: '28%', c: '#ef4444', t: 'Weak' },
          { w: '55%', c: '#f59e0b', t: 'Fair' },
          { w: '80%', c: '#e85d22', t: 'Good' },
          { w: '100%', c: '#22c55e', t: 'Strong' }
        ];
        const lvl = v.length === 0 ? levels[0] : levels[Math.min(4, Math.max(1, score))];
        pwBar.style.width = lvl.w;
        pwBar.style.background = lvl.c;
        pwText.textContent = lvl.t;
      });
    }

    // One-click demo credentials fill on Login page
    document.querySelectorAll('[data-demo-email]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        const emailEl = document.getElementById('login_email');
        const passEl = document.getElementById('login_password');
        if (emailEl) {
          emailEl.value = btn.getAttribute('data-demo-email') || '';
          emailEl.classList.remove('date-pulsed');
          void emailEl.offsetWidth;
          emailEl.classList.add('date-pulsed');
        }
        if (passEl) {
          passEl.value = btn.getAttribute('data-demo-pass') || '';
        }
        if (emailEl) emailEl.focus();
      });
    });

    // DataTables initialization
    if (window.jQuery && jQuery.fn.DataTable) {
      jQuery('.js-datatable').each(function () {
        jQuery(this).DataTable({
          pageLength: 10,
          order: [],
          language: {
            search: '',
            searchPlaceholder: 'Search...'
          }
        });
      });
    }

    // Client-side validation
    function validateForm(form) {
      let valid = true;
      let firstInvalid = null;
      form.querySelectorAll('.js-client-error').forEach(function (el) { el.remove(); });
      form.querySelectorAll('.is-invalid').forEach(function (el) { el.classList.remove('is-invalid'); });

      const fields = form.querySelectorAll('input, select, textarea');
      fields.forEach(function (field) {
        if (field.disabled || field.type === 'hidden' || field.offsetParent === null) return;
        let errorMsg = '';

        if (field.type === 'checkbox') {
          if (field.hasAttribute('required') && !field.checked) {
            errorMsg = 'Please check this box.';
          }
        } else {
          const val = field.value.trim();
          if (field.hasAttribute('required') && val === '') {
            errorMsg = (field.getAttribute('data-label') || 'This field') + ' is required.';
          } else if (field.type === 'email' && val !== '' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(val)) {
            errorMsg = 'Enter a valid email address.';
          } else if (field.hasAttribute('pattern') && val !== '') {
            const rx = new RegExp('^' + field.getAttribute('pattern') + '$');
            if (!rx.test(val)) {
              errorMsg = field.getAttribute('data-pattern-msg') || 'Invalid format.';
            }
          } else if (field.hasAttribute('minlength') && val !== '') {
            const minLen = parseInt(field.getAttribute('minlength'), 10);
            if (val.length < minLen) {
              errorMsg = 'Must be at least ' + minLen + ' characters.';
            }
          } else if (field.type === 'number' && val !== '' && field.hasAttribute('min')) {
            const minVal = parseFloat(field.getAttribute('min'));
            if (isNaN(parseFloat(val)) || parseFloat(val) < minVal) {
              errorMsg = 'Value must be at least ' + minVal + '.';
            }
          }
        }

        if (errorMsg !== '') {
          valid = false;
          if (!firstInvalid) firstInvalid = field;
          field.classList.add('is-invalid');
          const span = document.createElement('span');
          span.className = 'field-error js-client-error';
          span.textContent = errorMsg;
          field.parentNode.appendChild(span);
        }
      });

      if (firstInvalid) {
        firstInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' });
        firstInvalid.focus();
      }

      return valid;
    }

    // Bootstrap confirmation modal + action-only loader (supports form-level & button-level data-confirm)
    const modalEl = document.getElementById('confirmModal');
    const confirmMsgEl = document.getElementById('confirmModalMessage');
    const confirmTitleEl = document.getElementById('confirmModalTitle');
    const confirmOkBtn = document.getElementById('confirmModalOk');
    const bsModal = (modalEl && window.bootstrap) ? new bootstrap.Modal(modalEl) : null;
    let pendingForm = null;
    let pendingSubmitter = null;

    function submitPreservingButton(targetForm, submitter) {
      if (submitter && submitter.name) {
        const hidden = document.createElement('input');
        hidden.type = 'hidden';
        hidden.name = submitter.name;
        hidden.value = submitter.value;
        targetForm.appendChild(hidden);
      }
      targetForm.dataset.confirmed = '1';
      targetForm.submit();
    }

    document.addEventListener('submit', function (e) {
      const form = e.target;
      if (!form || form.tagName !== 'FORM') return;
      if (form.dataset.confirmed === '1' || isSubmittingWithLoader) {
        return;
      }

      const submitter = e.submitter || null;
      const shouldValidate = form.getAttribute('data-validate') === 'true';
      const confirmMessage = (submitter && submitter.getAttribute('data-confirm')) || form.getAttribute('data-confirm');
      const confirmTitle = (submitter && submitter.getAttribute('data-confirm-title')) || form.getAttribute('data-confirm-title') || 'Confirm Action';
      const loaderMsg = form.getAttribute('data-action-loader');

      if (!shouldValidate && !confirmMessage && !loaderMsg) {
        return;
      }

      if (shouldValidate && !validateForm(form)) {
        e.preventDefault();
        return;
      }

      if (confirmMessage && bsModal) {
        e.preventDefault();
        pendingForm = form;
        pendingSubmitter = submitter;
        confirmTitleEl.textContent = confirmTitle;
        confirmMsgEl.textContent = confirmMessage;
        bsModal.show();
        return;
      }

      if (loaderMsg) {
        e.preventDefault();
        isSubmittingWithLoader = true;
        runActionLoader(loaderMsg, function () {
          submitPreservingButton(form, submitter);
        });
      }
    });

    if (confirmOkBtn) {
      confirmOkBtn.addEventListener('click', function () {
        if (pendingForm) {
          const targetForm = pendingForm;
          const targetSubmitter = pendingSubmitter;
          pendingForm = null;
          pendingSubmitter = null;
          if (bsModal) bsModal.hide();
          isSubmittingWithLoader = true;
          runActionLoader('Confirming...', function () {
            submitPreservingButton(targetForm, targetSubmitter);
          });
        }
      });
    }

    // OTP countdown timer & short resend cooldown
    document.querySelectorAll('[data-otp-expires]').forEach(function (wrap) {
      const expiresAt = parseInt(wrap.getAttribute('data-otp-expires'), 10);
      const out = wrap.querySelector('[data-otp-countdown]');
      if (!expiresAt || !out) return;

      function tickOtp() {
        const diff = expiresAt - Math.floor(Date.now() / 1000);
        if (diff <= 0) {
          wrap.classList.add('is-expired');
          const isFil = (root.getAttribute('data-lang') || 'en') === 'fil';
          out.textContent = isFil ? 'Nag-expire na' : 'Expired';
          return;
        }
        const m = String(Math.floor(diff / 60)).padStart(2, '0');
        const s = String(diff % 60).padStart(2, '0');
        out.textContent = m + ':' + s;
        setTimeout(tickOtp, 1000);
      }
      tickOtp();
    });

    document.querySelectorAll('[data-otp-resend-sent]').forEach(function (btn) {
      const sentAt = parseInt(btn.getAttribute('data-otp-resend-sent'), 10);
      if (!sentAt) return;
      const cooldownSec = 25;

      function tickCooldown() {
        const remaining = (sentAt + cooldownSec) - Math.floor(Date.now() / 1000);
        const isFil = (root.getAttribute('data-lang') || 'en') === 'fil';
        const baseLabel = isFil ? 'Ipadala Muli ang Code' : 'Resend Code';
        if (remaining > 0) {
          btn.disabled = true;
          btn.textContent = baseLabel + ' (' + remaining + 's)';
          setTimeout(tickCooldown, 1000);
        } else {
          btn.disabled = false;
          btn.textContent = baseLabel;
        }
      }
      tickCooldown();
    });

    // WebAuthn Passkeys helpers
    function b64urlToBuf(b64url) {
      const pad = '='.repeat((4 - (b64url.length % 4)) % 4);
      const b64 = (b64url + pad).replace(/-/g, '+').replace(/_/g, '/');
      const bin = atob(b64);
      const bytes = new Uint8Array(bin.length);
      for (let i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i);
      return bytes.buffer;
    }

    function bufToB64url(buf) {
      const bytes = new Uint8Array(buf);
      let str = '';
      for (let i = 0; i < bytes.length; i++) str += String.fromCharCode(bytes[i]);
      return btoa(str).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
    }

    function showPasskeyMessage(boxId, textId, msg, isSuccess) {
      const box = document.getElementById(boxId);
      const text = document.getElementById(textId);
      if (!box || !text) return;
      box.className = 'alert-box ' + (isSuccess ? 'success' : 'error');
      text.textContent = msg;
      box.style.display = 'flex';
    }

    // Rider Account: Add Passkey
    const addPasskeyBtn = document.getElementById('addPasskeyBtn');
    if (addPasskeyBtn) {
      addPasskeyBtn.addEventListener('click', async function () {
        const isFil = (root.getAttribute('data-lang') || 'en') === 'fil';
        if (!window.PublicKeyCredential || !navigator.credentials) {
          showPasskeyMessage(
            'passkeyRegisterAlert',
            'passkeyRegisterAlertText',
            isFil ? 'Hindi suportado ang passkeys sa browser o koneksyong ito.' : 'Passkeys are not supported in this browser or context.',
            false
          );
          return;
        }

        addPasskeyBtn.disabled = true;
        try {
          const beginRes = await fetch('index.php?page=account&action=passkeyRegisterBegin', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: '{}'
          });
          const beginData = await beginRes.json();
          if (!beginRes.ok || !beginData.ok) {
            throw new Error(beginData.error || 'Could not start passkey registration.');
          }

          const opts = beginData.options;
          const publicKey = {
            challenge: b64urlToBuf(opts.challenge),
            rp: opts.rp,
            user: {
              id: b64urlToBuf(opts.user.id),
              name: opts.user.name,
              displayName: opts.user.displayName
            },
            pubKeyCredParams: opts.pubKeyCredParams,
            timeout: opts.timeout || 60000,
            attestation: opts.attestation || 'none',
            authenticatorSelection: opts.authenticatorSelection || { residentKey: 'preferred', userVerification: 'preferred' },
            excludeCredentials: (opts.excludeCredentials || []).map(function (c) {
              return { type: c.type, id: b64urlToBuf(c.id) };
            })
          };

          const cred = await navigator.credentials.create({ publicKey: publicKey });
          if (!cred) {
            throw new Error(isFil ? 'Kinansela ang paglikha ng passkey.' : 'Passkey creation was cancelled.');
          }

          const nameInput = document.getElementById('newPasskeyName');
          const finishRes = await fetch('index.php?page=account&action=passkeyRegisterFinish', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
              id: cred.id,
              deviceName: nameInput ? nameInput.value.trim() : '',
              clientDataJSON: bufToB64url(cred.response.clientDataJSON),
              attestationObject: bufToB64url(cred.response.attestationObject)
            })
          });
          const finishData = await finishRes.json();
          if (!finishRes.ok || !finishData.ok) {
            throw new Error(finishData.error || 'Failed to save passkey.');
          }

          showPasskeyMessage(
            'passkeyRegisterAlert',
            'passkeyRegisterAlertText',
            isFil ? 'Matagumpay na naidagdag ang passkey!' : 'Passkey added successfully!',
            true
          );
          setTimeout(function () { window.location.reload(); }, 600);
        } catch (err) {
          showPasskeyMessage(
            'passkeyRegisterAlert',
            'passkeyRegisterAlertText',
            err && err.message ? err.message : 'Passkey registration failed.',
            false
          );
        } finally {
          addPasskeyBtn.disabled = false;
        }
      });
    }

    // Passkey Sign-In page
    const passkeyLoginBtn = document.getElementById('passkeyLoginBtn');
    if (passkeyLoginBtn) {
      passkeyLoginBtn.addEventListener('click', async function () {
        const isFil = (root.getAttribute('data-lang') || 'en') === 'fil';
        if (!window.PublicKeyCredential || !navigator.credentials) {
          showPasskeyMessage(
            'passkeyLoginAlert',
            'passkeyLoginAlertText',
            isFil ? 'Hindi suportado ang passkeys sa browser o koneksyong ito.' : 'Passkeys are not supported in this browser or context.',
            false
          );
          return;
        }

        const idInput = document.getElementById('passkey_identifier');
        const identifier = idInput ? idInput.value.trim() : '';

        passkeyLoginBtn.disabled = true;
        try {
          const beginRes = await fetch('index.php?page=auth&action=passkeyBegin', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ identifier: identifier })
          });
          const beginData = await beginRes.json();
          if (!beginRes.ok || !beginData.ok) {
            throw new Error(beginData.error || 'Could not start passkey sign-in.');
          }

          const opts = beginData.options;
          const publicKey = {
            challenge: b64urlToBuf(opts.challenge),
            rpId: opts.rpId,
            timeout: opts.timeout || 60000,
            userVerification: opts.userVerification || 'preferred'
          };
          if (opts.allowCredentials && opts.allowCredentials.length > 0) {
            publicKey.allowCredentials = opts.allowCredentials.map(function (c) {
              return { type: c.type, id: b64urlToBuf(c.id) };
            });
          }

          const assertion = await navigator.credentials.get({ publicKey: publicKey });
          if (!assertion) {
            throw new Error(isFil ? 'Kinansela ang pag-sign in gamit ang passkey.' : 'Passkey sign-in was cancelled.');
          }

          const finishRes = await fetch('index.php?page=auth&action=passkeyFinish', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
              id: assertion.id,
              clientDataJSON: bufToB64url(assertion.response.clientDataJSON),
              authenticatorData: bufToB64url(assertion.response.authenticatorData),
              signature: bufToB64url(assertion.response.signature),
              userHandle: assertion.response.userHandle ? bufToB64url(assertion.response.userHandle) : null
            })
          });
          const finishData = await finishRes.json();
          if (!finishRes.ok || !finishData.ok) {
            throw new Error(finishData.error || 'Passkey verification failed.');
          }

          window.location.href = finishData.redirect || 'index.php?page=dashboard';
        } catch (err) {
          showPasskeyMessage(
            'passkeyLoginAlert',
            'passkeyLoginAlertText',
            err && err.message ? err.message : 'Passkey sign-in failed.',
            false
          );
          passkeyLoginBtn.disabled = false;
        }
      });
    }
  });
})();
