"""Local HTTP checks for the public landing page (PRD §4.1, LP-01 to LP-08)."""
from pathlib import Path
import http.cookiejar
import json
import secrets
import subprocess
import urllib.error
import urllib.parse
import urllib.request

ROOT = Path(__file__).resolve().parents[1]
BASE = 'http://localhost:8080/'
TOKEN = secrets.token_hex(4)
PASSWORD = 'Fixture-pass-' + secrets.token_hex(4)
EVENT = 'Landing Secret Event ' + TOKEN
ABOUT = 'Founded for landing test ' + TOKEN


def php(code):
    result = subprocess.run([str(ROOT / 'local/wp.sh'), 'eval-file', '-'], cwd=ROOT,
                            input='<?php\n' + code, text=True, capture_output=True, check=True)
    return json.loads(result.stdout)


def check(condition, label):
    if not condition:
        raise AssertionError(label)
    print('PASS:', label)


def browser():
    return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))


def request(client, url, data=None):
    body = urllib.parse.urlencode(data).encode() if data is not None else None
    try:
        response = client.open(urllib.request.Request(url, data=body), timeout=30)
    except urllib.error.HTTPError as error:
        response = error
    return response.status, response.headers, response.read().decode()


def set_content(values):
    php('update_option(B2B_LANDING_OPTION, b2b_sanitize_landing_content(json_decode(%s, true))); echo 1;' % json.dumps(json.dumps(values)))


fixture = php('''
$t = %s; $p = %s; add_filter('pre_wp_mail', '__return_true');
$saved = array('option' => get_option(B2B_LANDING_OPTION, null), 'show' => get_option('show_on_front'), 'front' => (int) get_option('page_on_front'), 'version' => get_option('b2b_landing_page_version'));
require_once ABSPATH . 'wp-admin/includes/image.php';
$im = imagecreatetruecolor(40, 30); $file = wp_tempnam('ee-landing') . '.jpg'; imagejpeg($im, $file);
$upload = wp_upload_bits('ee-landing-' . $t . '.jpg', null, file_get_contents($file));
$image = wp_insert_attachment(array('post_mime_type' => 'image/jpeg', 'post_title' => 'Landing ' . $t, 'post_status' => 'inherit', 'post_excerpt' => 'Forum ' . $t), $upload['file']);
wp_update_attachment_metadata($image, wp_generate_attachment_metadata($image, $upload['file']));
$doc = wp_insert_post(array('post_type' => 'attachment', 'post_mime_type' => 'application/pdf', 'post_title' => 'Not an image', 'post_status' => 'inherit'));
$u = wp_insert_user(array('user_login' => 'ee-landing-' . $t, 'user_email' => 'ee-landing-' . $t . '@example.com', 'user_pass' => $p, 'role' => B2B_COMPANY_ROLE));
update_user_meta($u, 'account_status', 'approved'); update_user_meta($u, 'company_name', 'Landing ' . $t);
$c = b2b_create_company_after_registration($u);
$e = wp_insert_post(array('post_type' => 'event', 'post_status' => 'publish', 'post_title' => 'Landing Secret Event ' . $t));
echo wp_json_encode(array('saved' => $saved, 'image' => $image, 'doc' => $doc, 'u' => $u, 'c' => $c, 'e' => $e));
''' % (json.dumps(TOKEN), json.dumps(PASSWORD)))

try:
    # One-time setup: the Home page becomes the front page and is not duplicated.
    setup = php('''
    wp_set_current_user(1); $role = get_option('um_role_company_meta'); $stale = array_merge($role, array('_um_url_email_activate' => home_url('/'), '_um_login_redirect_url' => home_url('/')));
    update_option('um_role_company_meta', $stale);
    delete_option('b2b_landing_page_version'); update_option('show_on_front', 'page');
    update_option('page_on_front', (int) get_page_by_path('b2b-dashboard')->ID);
    b2b_setup_landing_page(); $first = (int) get_option('page_on_front');
    $fixed = get_option('um_role_company_meta'); $dash = get_permalink(get_page_by_path('b2b-dashboard'));
    $redirects = $fixed['_um_url_email_activate'] === $dash && $fixed['_um_login_redirect_url'] === $dash; update_option('um_role_company_meta', $role);
    delete_option('b2b_landing_page_version'); b2b_setup_landing_page();
    $pages = array_filter(get_posts(array('post_type' => 'page', 'posts_per_page' => -1, 's' => '[b2b_landing')), function ($p) { return has_shortcode($p->post_content, 'b2b_landing'); });
    $own = wp_insert_post(array('post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Own front page', 'post_content' => 'Hello'));
    delete_option('b2b_landing_page_version'); update_option('page_on_front', $own); b2b_setup_landing_page(); $kept = (int) get_option('page_on_front');
    update_option('page_on_front', $first); wp_delete_post($own, true);
    echo wp_json_encode(array('front_is_landing' => has_shortcode(get_post_field('post_content', $first), 'b2b_landing'), 'pages' => count($pages), 'kept' => $kept === $own, 'redirects' => $redirects));
    ''')
    check(setup['front_is_landing'], 'setup replaces the dashboard front page with the landing page')
    check(setup['pages'] == 1, 'running setup again does not create a second landing page')
    check(setup['kept'], 'setup keeps a front page the administrator chose')
    check(setup['redirects'], 'company login and activation redirects move from the site root to the dashboard')

    # Sanitizing: only image attachments, only Google Maps embed links, valid email.
    clean = php('''
    $v = b2b_sanitize_landing_content(array('hero_image' => %d, 'gallery' => '%d,%d,999999', 'map_url' => 'https://evil.example/maps/embed?x', 'email' => 'not-an-email', 'phone' => '<b>123</b>'));
    $pasted = b2b_sanitize_landing_content(array('map_url' => '<iframe src="https://www.google.com/maps/embed?pb=!1m1&amp;x=1" width="600"></iframe>'));
    echo wp_json_encode(array('hero' => $v['hero_image'], 'gallery' => $v['gallery'], 'map' => $v['map_url'], 'email' => $v['email'], 'phone' => $v['phone'], 'pasted' => $pasted['map_url']));
    ''' % (fixture['doc'], fixture['image'], fixture['doc']))
    check(clean['hero'] == 0 and clean['gallery'] == [fixture['image']], 'only image attachments are saved')
    check(clean['map'] == '' and clean['email'] == '', 'foreign map links and invalid emails are dropped')
    check(clean['phone'] == '123', 'text fields are stripped of markup')
    check(clean['pasted'].startswith('https://www.google.com/maps/embed?pb=') and '&amp;' not in clean['pasted'], 'pasted embed code keeps only the map link')

    # Guest: full content.
    set_content({'about': ABOUT + ' <script>alert(1)</script>', 'hero_image': fixture['image'],
                 'gallery': str(fixture['image']), 'address': 'Street 1', 'phone': '+387 33 000 000', 'email': 'info@example.com',
                 'hours': 'Mon-Fri', 'map_url': 'https://www.google.com/maps/embed?pb=' + TOKEN,
                 'types': [{'title': 'Trade fairs', 'text': 'Fairs'}, {'title': ''}, {'title': 'Forums'}, {'title': 'Networking'}]})
    guest = browser()
    status, headers, html = request(guest, BASE)
    check(status == 200 and 'ee-view-landing' in html, 'guests see the landing page on the front page')
    check('css/landing.css' in html, 'landing styles load on the landing page')
    check(ABOUT in html and '<script>alert(1)' not in html, 'about text is shown and escaped (LP-01)')
    check('id="gallery"' in html and 'Forum ' + TOKEN in html, 'gallery shows photos with captions (LP-03)')
    check('Trade fairs' in html and 'Forums' in html and html.count('class="ee-landing-type"') == 3, 'event types are shown and empty ones hidden (LP-04)')
    check('id="contact"' in html and 'tel:+38733000000' in html and 'maps/embed?pb=' + TOKEN in html, 'contact details and map are shown (LP-05)')
    signup = php('echo wp_json_encode(um_get_core_page("register"));')
    login = php('echo wp_json_encode(um_get_core_page("login"));')
    check(signup in html and 'Register your company' in html, 'guests get a company registration call to action (LP-06)')
    check(login in html and 'Log in' in html, 'guests get a login link (LP-07)')
    check('name="viewport"' in html and '@media' in Path(ROOT / 'assets/css/landing.css').read_text(), 'page is responsive (LP-08)')
    check(EVENT not in html, 'no event is listed publicly (PRD §9.1)')
    check('Go to dashboard' not in html, 'guests are not offered the dashboard')

    # Empty sections are left out, along with their navigation links.
    set_content({'gallery': ''})
    _, _, html = request(guest, BASE)
    check('id="gallery"' not in html and 'href="#gallery"' not in html, 'gallery and its link are hidden without photos')
    check('id="contact"' not in html and 'href="#contact"' not in html, 'contact and its link are hidden without details')

    # Signed-in company: dashboard link instead of registration, no shared caching.
    company = browser()
    request(company, BASE + 'wp-login.php')
    request(company, BASE + 'wp-login.php', {'log': 'ee-landing-' + TOKEN, 'pwd': PASSWORD, 'testcookie': '1'})
    status, headers, html = request(company, BASE)
    dashboard = php('echo wp_json_encode(b2b_page_url("b2b_dashboard", "b2b-dashboard"));')
    check(status == 200 and 'Go to dashboard' in html and dashboard in html, 'signed-in companies get a dashboard link')
    check(signup not in html and 'Ready to meet new business partners' not in html, 'signed-in companies are not asked to register')
    check('no-cache' in headers.get('Cache-Control', '') or 'no-store' in headers.get('Cache-Control', ''), 'signed-in landing page is not cached')
finally:
    php('''
    $s = json_decode(%s, true); require_once ABSPATH . 'wp-admin/includes/user.php';
    if (null === $s['option']) { delete_option(B2B_LANDING_OPTION); } else { update_option(B2B_LANDING_OPTION, $s['option']); }
    update_option('show_on_front', $s['show']); update_option('page_on_front', $s['front']);
    if (false === $s['version']) { delete_option('b2b_landing_page_version'); } else { update_option('b2b_landing_page_version', $s['version']); }
    wp_delete_attachment(%d, true); wp_delete_post(%d, true); wp_delete_post(%d, true); wp_delete_post(%d, true); wp_delete_user(%d); echo 1;
    ''' % (json.dumps(json.dumps(fixture['saved'])), fixture['image'], fixture['doc'], fixture['e'], fixture['c'], fixture['u']))
