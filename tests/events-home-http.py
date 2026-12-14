"""Company login defaults to Events; dashboard links redirect and profile recovery stays available."""
from html import unescape
from pathlib import Path
import http.cookiejar
import json
import re
import secrets
import subprocess
import time
import urllib.error
import urllib.parse
import urllib.request

ROOT = Path(__file__).resolve().parents[1]
BASE = 'http://localhost:8080/'
TOKEN = secrets.token_hex(4)
PASSWORD = 'Fixture-pass-' + secrets.token_hex(4)


def php(code):
    result = subprocess.run([str(ROOT / 'local/wp.sh'), 'eval-file', '-'], input='<?php\n' + code,
                            cwd=ROOT, text=True, capture_output=True, check=True)
    return json.loads(result.stdout)


def check(ok, label):
    if not ok:
        raise AssertionError(label)
    print('PASS:', label, flush=True)


def browser():
    return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))


def request(client, url, data=None):
    body = urllib.parse.urlencode(data).encode() if data is not None else None
    try:
        response = client.open(urllib.request.Request(url, data=body), timeout=30)
    except urllib.error.HTTPError as error:
        response = error
    return response.status, response.geturl(), response.read().decode('utf-8-sig')


def login(name, target=None):
    client = browser()
    request(client, BASE + 'wp-login.php')
    fields = {'log': 'ee-home-' + name + '-' + TOKEN, 'pwd': PASSWORD, 'testcookie': '1'}
    if target:
        fields['redirect_to'] = target
    return client, request(client, BASE + 'wp-login.php', fields)


fixture = php('''
if ('local' !== wp_get_environment_type()) { throw new RuntimeException('Local only'); }
$t=%s; $password=%s; add_filter('pre_wp_mail','__return_true');
$f=array('users'=>array(),'pages'=>array(),'role'=>get_option('um_role_company_meta'),'version'=>get_option('b2b_company_events_home_version'));
foreach(array('company','repair','admin') as $name) {
 $u=wp_insert_user(array('user_login'=>'ee-home-'.$name.'-'.$t,'user_email'=>'ee-home-'.$name.'-'.$t.'@example.com','user_pass'=>$password,'role'=>$name==='admin'?'administrator':B2B_COMPANY_ROLE));
 $f['users'][$name]=$u; update_user_meta($u,'account_status','approved'); update_user_meta($u,'company_name','Events home '.$t.' '.$name); update_user_meta($u,'company_tax_id','HOME'.strtoupper($t).$name);
 if($name==='company') { b2b_create_company_after_registration($u); }
}
update_user_meta($f['users']['repair'],'b2b_company_setup_error','fixture_failure');
$events=wp_insert_post(array('post_type'=>'page','post_status'=>'publish','post_name'=>'home-events-'.$t,'post_title'=>'Custom Events '.$t,'post_content'=>'[b2b_events]')); $f['pages'][]=$events;
$legacy=wp_insert_post(array('post_type'=>'page','post_status'=>'publish','post_name'=>'old-company-home-'.$t,'post_title'=>'Retired dashboard '.$t,'post_content'=>'[b2b_dashboard]')); $f['pages'][]=$legacy;
$event=wp_insert_post(array('post_type'=>'event','post_status'=>'publish','post_title'=>'Events home deep link '.$t,'post_content'=>'Event details')); $f['event']=$event;
$f['events']=get_permalink($events); $f['legacy']=get_permalink($legacy); $f['event_url']=get_permalink($event); $f['profile']=b2b_page_url('b2b_my_company','my-company'); $f['login']=um_get_core_page('login');
$stale=$f['role']; $stale['_um_login_redirect_url']=$f['legacy']; $stale['_um_url_email_activate']=$f['legacy']; update_option('um_role_company_meta',$stale);
echo wp_json_encode($f);
''' % (json.dumps(TOKEN), json.dumps(PASSWORD)))

try:
    company, result = login('company')
    status, url, html = result
    check(status == 200 and url == fixture['events'] and '<h1>Events</h1>' in html, 'native company login defaults to Events with a custom page slug')
    check('>Dashboard</a>' not in html and 'Profile completeness' not in html and 'Your company</h2>' not in html, 'dashboard navigation and cards are removed')
    nav = re.search(r'<nav class="ee-nav".*?</nav>', html, re.S).group(0)
    check(nav.find('>Events</a>') < nav.find('>My company</a>') and 'aria-current="page">Events</a>' in nav, 'Events is the first and active navigation item')
    brand = unescape(re.search(r'<a class="ee-brand" href="([^"]+)"', html).group(1))
    check(brand == fixture['events'], 'application logo links to Events')
    check(request(company, fixture['legacy'])[1] == fixture['events'], 'custom legacy dashboard URL redirects to Events')
    check(login('company', fixture['legacy'])[1][1] == fixture['events'], 'login return to retired dashboard resolves directly to Events')
    check(login('company', fixture['event_url'])[1][1] == fixture['event_url'], 'an explicit event login return is preserved')
    check(login('company', 'https://untrusted.example/')[1][1] == fixture['events'], 'external login return is refused')
    check(login('company', BASE + 'wp-admin/')[1][1] == fixture['events'], 'company login never defaults to WP Admin')
    _, url, _ = request(browser(), fixture['legacy'])
    check(url.startswith(fixture['login']) and urllib.parse.unquote(urllib.parse.parse_qs(urllib.parse.urlparse(url).query).get('redirect_to', [''])[0]) == fixture['events'], 'guest dashboard bookmark leads through login back to Events')
    # UM login must work even while the saved role URL still points to the retired dashboard.
    um = browser()
    _, _, html = request(um, fixture['login'])
    form = next(form for form in re.findall(r'<form[^>]*>(.*?)</form>', html, re.S) if 'name="form_id"' in form)
    fields = {}
    for tag in re.findall(r'<input[^>]*>', form):
        name = re.search(r'name="([^"]+)"', tag)
        if not name:
            continue
        value = re.search(r'value="([^"]*)"', tag)
        key = unescape(name.group(1))
        fields[key] = unescape(value.group(1)) if value else ''
        if key.startswith('username'):
            fields[key] = 'ee-home-company-' + TOKEN
        if key.startswith('user_password'):
            fields[key] = PASSWORD
    time.sleep(3)
    status, url, html = request(um, fixture['login'], fields)
    check(status == 200 and url == fixture['events'], 'Ultimate Member login defaults to Events before saved role URLs are migrated')
    migrated = php('wp_set_current_user(%d); delete_option("b2b_company_events_home_version"); b2b_setup_company_events_home(); $m=get_option("um_role_company_meta"); echo wp_json_encode(array($m["_um_login_redirect_url"],$m["_um_url_email_activate"]));' % fixture['users']['admin'])
    check(migrated == [fixture['events'], fixture['events']], 'one-time migration repoints both company role URLs to Events')
    _, _, html = request(company, BASE)
    check('View events' in html and fixture['events'] in html and 'Go to dashboard' not in html and '>Dashboard</a>' not in html, 'signed-in landing links open Events')
    _, _, html = request(company, fixture['profile'])
    check('>Events</a>' in html and '>Dashboard</a>' not in html, 'company profile breadcrumb points to Events')
    repair, result = login('repair')
    check(result[1] == fixture['events'], 'approved account with missing profile still lands on Events')
    _, _, html = request(repair, fixture['profile'])
    nonce = re.search(r'name="b2b_setup_nonce" value="([^"]+)"', html).group(1)
    _, _, html = request(repair, fixture['profile'], {'b2b_retry_company_setup': '1', 'b2b_setup_nonce': 'invalid'})
    check('Security check failed' in html, 'profile recovery refuses a forged nonce')
    _, _, html = request(repair, fixture['profile'], {'b2b_retry_company_setup': '1', 'b2b_setup_nonce': nonce})
    check('Your company profile has been created.' in html and 'Events home ' + TOKEN + ' repair' in html, 'My company retains company-creation retry after dashboard removal')
    _, result = login('admin')
    check('page=b2b-overview' in result[1] and 'Registered companies' in result[2], 'administrator Overview remains the default administrator destination')
finally:
    php('''
    if ('local' !== wp_get_environment_type()) { throw new RuntimeException('Local only'); }
    $f=json_decode(%s,true); require_once ABSPATH.'wp-admin/includes/user.php';
    foreach($f['users'] as $id) { $company=b2b_get_user_company_id($id); if($company) { wp_delete_post($company,true); } wp_delete_user($id); }
    foreach($f['pages'] as $id) { wp_delete_post($id,true); } wp_delete_post($f['event'],true);
    update_option('um_role_company_meta',$f['role']);
    if(false===$f['version']) { delete_option('b2b_company_events_home_version'); } else { update_option('b2b_company_events_home_version',$f['version']); }
    echo 'true';
    ''' % json.dumps(json.dumps(fixture)))
