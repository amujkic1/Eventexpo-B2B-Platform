"""Local HTTP approval checks: confirmation, review reasons, UM integration and concurrency."""
from concurrent.futures import ThreadPoolExecutor
from html import unescape
from pathlib import Path
import base64
import http.cookiejar
import json
import re
import secrets
import subprocess
import threading
import urllib.error
import urllib.parse
import urllib.request

ROOT = Path(__file__).resolve().parents[1]
BASE = 'http://localhost:8080/'
TOKEN = secrets.token_hex(4)
PASSWORD = 'Fixture-pass-' + secrets.token_hex(4)


def php(code):
    r = subprocess.run([str(ROOT / 'local/wp.sh'), 'eval-file', '-'], input='<?php\n' + code,
                       text=True, capture_output=True, check=True, cwd=ROOT)
    return json.loads(r.stdout)


def check(ok, label):
    if not ok:
        raise AssertionError(label)
    print('PASS:', label, flush=True)


def browser():
    jar = http.cookiejar.CookieJar()
    return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar)), jar


def request(client, url, data=None, headers=None):
    body = urllib.parse.urlencode(data, doseq=True).encode() if data is not None else None
    try:
        r = client.open(urllib.request.Request(url, data=body, headers=headers or {}), timeout=30)
    except urllib.error.HTTPError as error:
        r = error
    return r.status, r.geturl(), r.read().decode('utf-8-sig')


def login(name):
    client, jar = browser()
    request(client, BASE + 'wp-login.php')
    response = request(client, BASE + 'wp-login.php', {'log': name, 'pwd': PASSWORD, 'testcookie': '1'})
    return client, jar, response


def review_form(client, ids, action, user=0):
    url = BASE + 'wp-admin/admin.php?' + urllib.parse.urlencode({'page': 'b2b-company-review', 'companies': ','.join(map(str, ids)), 'review': action, 'user_id': user})
    status, _, html = request(client, url)
    check(status == 200 and 'I confirm this review action' in html, action + ' opens confirmation form')
    return {unescape(n): unescape(v) for n, v in re.findall(r'<input[^>]*name="([^"]+)"[^>]*value="([^"]*)"', html) if n in ('action', 'companies', 'review', 'user_id', '_wpnonce')}


fixture = php('''
if ('local' !== wp_get_environment_type()) { throw new RuntimeException('Local only'); }
$t=%s; $password=%s; add_filter('pre_wp_mail','__return_true');
$f=array('users'=>array(),'companies'=>array());
foreach(array('admin','second') as $name) { $f[$name]=wp_insert_user(array('user_login'=>'ee-reviewhttp-'.$name.'-'.$t,'user_email'=>'ee-reviewhttp-'.$name.'-'.$t.'@example.com','user_pass'=>$password,'role'=>'administrator')); $f['users'][]=$f[$name]; }
wp_set_current_user($f['admin']);
for($i=0;$i<6;$i++) {
 $u=wp_insert_user(array('user_login'=>'ee-reviewhttp-'.$i.'-'.$t,'user_email'=>'ee-reviewhttp-'.$i.'-'.$t.'@example.com','user_pass'=>$password,'role'=>B2B_COMPANY_ROLE)); $f['users'][]=$u; $f['accounts'][]=$u;
 update_user_meta($u,'company_name','ReviewHTTP '.$t.' '.$i); update_user_meta($u,'account_status',$i===5?'approved':'awaiting_email_confirmation');
 if($i!==5) { b2b_enroll_company_application($u); }
 if($i!==4) { $f['companies'][$i]=b2b_create_company_after_registration($u); }
 if(in_array($i,array(0,2,3,4),true)) { update_user_meta($u,'account_secret_hash',str_repeat('a',40)); update_user_meta($u,'account_secret_hash_expiry',time()+3600); $_REQUEST['hash']=str_repeat('a',40); b2b_confirm_company_email($u); }
}
$app=WP_Application_Passwords::create_new_application_password($f['accounts'][0],array('name'=>'Approval HTTP fixture')); if(is_wp_error($app)) { throw new RuntimeException('Application password fixture failed'); } $f['app_password']=$app[0];
$f['cookie_name']=LOGGED_IN_COOKIE; $token=WP_Session_Tokens::get_instance($f['accounts'][0])->create(time()+3600); $f['stale_cookie']=wp_generate_auth_cookie($f['accounts'][0],time()+3600,'logged_in',$token);
echo wp_json_encode($f);
''' % (json.dumps(TOKEN), json.dumps(PASSWORD)))


def state(index):
    return php('echo wp_json_encode(b2b_company_application_state(%d));' % fixture['accounts'][index])


try:
    admin, _, _ = login('ee-reviewhttp-admin-' + TOKEN)
    second, _, _ = login('ee-reviewhttp-second-' + TOKEN)
    company, _, _ = login('ee-reviewhttp-5-' + TOKEN)
    anon, _ = browser()
    endpoint = BASE + 'wp-admin/admin-post.php'
    c = fixture['companies']['0']
    pending, pending_jar, response = login('ee-reviewhttp-0-' + TOKEN)
    check(not any(cookie.name.startswith('wordpress_logged_in') for cookie in pending_jar), 'verified pending account cannot log in')
    basic = 'Basic ' + base64.b64encode(('ee-reviewhttp-0-' + TOKEN + ':' + fixture['app_password']).encode()).decode()
    check(request(anon, BASE + 'wp-json/wp/v2/users/me', headers={'Authorization': basic})[0] == 401, 'pending account cannot authenticate with an application password')
    # Even a cryptographically valid old session cookie cannot authorize a pending account.
    stale, stale_jar = browser()
    stale_jar.set_cookie(http.cookiejar.Cookie(0, fixture['cookie_name'], fixture['stale_cookie'], None, False, 'localhost.local', False, False, '/', True, False, None, False, None, None, {}))
    _, _, html = request(stale, BASE + 'b2b-dashboard/')
    check('Welcome,' not in html and 'ReviewHTTP ' + TOKEN not in html, 'stale session cannot access company dashboard')
    listing = BASE + 'wp-admin/edit.php?post_type=company&b2b_account_status=awaiting_admin_review&s=' + TOKEN
    _, _, html = request(admin, listing)
    check('Awaiting review' in html and all('ReviewHTTP ' + TOKEN + ' ' + str(i) in html for i in (0, 2, 3)) and 'ReviewHTTP ' + TOKEN + ' 1</a>' not in html, 'company review queue contains only verified pending profiles')
    detail = BASE + 'wp-admin/post.php?post=' + str(c) + '&action=edit'
    _, _, html = request(admin, detail)
    check('Email verified:' in html and 'review=approve' in html and 'review=reject' in html and 'access=deactivate' not in html, 'pending detail offers review actions and verification time')
    form = review_form(admin, [c], 'reject')
    for client, fields, label in ((admin, dict(form, _wpnonce='invalid', confirmed='1'), 'forged nonce'), (admin, form, 'missing confirmation'), (company, dict(form, confirmed='1'), 'company permission'), (anon, dict(form, confirmed='1'), 'guest permission')):
        check(request(client, endpoint, fields)[0] == 403 and state(0) == 'pending', label + ' is refused without changing decision')
    check(request(admin, endpoint + '?' + urllib.parse.urlencode(dict(form, confirmed='1')))[0] == 403, 'GET cannot execute a review action')
    _, _, html = request(admin, endpoint, dict(form, confirmed='1', reason=' '))
    check(state(0) == 'pending' and 'Rejection requires a reason' in html, 'empty rejection reason is rejected server-side')
    reason = 'Cannot verify company ' + TOKEN
    _, _, html = request(admin, endpoint, dict(form, confirmed='1', reason=reason))
    check(state(0) == 'rejected' and reason in html and 'review=reopen' in html, 'rejection retains account, records reason and offers reconsideration')
    form = review_form(admin, [c], 'reopen')
    request(admin, endpoint, dict(form, confirmed='1', reason='Reconsidered'))
    check(state(0) == 'pending', 'reopen returns rejected account to pending review')
    forms = [review_form(admin, [c], 'approve'), review_form(second, [c], 'approve')]
    barrier = threading.Barrier(2)
    def approve(pair):
        client, fields = pair
        barrier.wait()
        return request(client, endpoint, dict(fields, confirmed='1'))
    with ThreadPoolExecutor(max_workers=2) as pool:
        responses = list(pool.map(approve, zip((admin, second), forms)))
    history = php('echo wp_json_encode(get_post_meta(%d,"_b2b_access_history"));' % c)
    check(state(0) == 'approved' and sum(row['action'] == 'approved' for row in history) == 1 and len(history) == 3, 'concurrent administrators produce exactly one approval and history entry')
    approved, approved_jar, response = login('ee-reviewhttp-0-' + TOKEN)
    check(any(cookie.name.startswith('wordpress_logged_in') for cookie in approved_jar) and 'Welcome,' in response[2], 'approved company can log in to its dashboard')
    check(request(anon, BASE + 'wp-json/wp/v2/users/me', headers={'Authorization': basic})[0] == 200, 'application password works after explicit approval')
    # Bulk approval reports each result and never approves an unverified account.
    mixed = [fixture['companies'][str(i)] for i in (0, 1, 2)]
    form = review_form(admin, mixed, 'approve')
    _, _, html = request(admin, endpoint, dict(form, confirmed='1'))
    check(state(1) == 'pending_email' and state(2) == 'approved' and 'not eligible' in html and 'Already has this decision' in html, 'mixed bulk approval approves eligible account and reports skipped or unchanged accounts')
    # The list's real bulk action must lead to confirmation, not execute the decision.
    _, _, html = request(admin, listing)
    nonce = re.search(r'id="_wpnonce" name="_wpnonce" value="([^"]+)"', html).group(1)
    status, url, html = request(admin, BASE + 'wp-admin/edit.php', {'post_type': 'company', 'action': 'b2b_approve', '_wpnonce': nonce, 'post[]': [fixture['companies']['3']]})
    check(status == 200 and 'I confirm this review action' in html and state(3) == 'pending', 'native company bulk approval opens explicit confirmation')
    # Native UM approval links also enter the shared confirmation screen.
    _, _, html = request(admin, BASE + 'wp-admin/users.php?s=ee-reviewhttp-3-' + TOKEN)
    links = [unescape(v) for v in re.findall(r'href=[\'\"]([^\'\"]+)[\'\"]', html) if 'um_adm_action=approve_user' in v]
    check(bool(links), 'Ultimate Member exposes its native approve link')
    status, _, html = request(admin, links[0])
    check(status == 200 and 'I confirm this review action' in html and state(3) == 'pending', 'Ultimate Member approval requires shared confirmation')
    # Rejection from UM must collect the same mandatory reason.
    _, _, html = request(admin, BASE + 'wp-admin/users.php?s=ee-reviewhttp-3-' + TOKEN)
    links = [unescape(v) for v in re.findall(r'href=[\'\"]([^\'\"]+)[\'\"]', html) if 'um_adm_action=reject_user' in v]
    status, _, html = request(admin, links[0])
    check(status == 200 and 'required; emailed to the company' in html and state(3) == 'pending', 'Ultimate Member rejection opens reason form without changing state')
    _, _, html = request(admin, BASE + 'wp-admin/users.php?s=ee-reviewhttp-3-' + TOKEN)
    native_nonce = re.search(r'id="_wpnonce" name="_wpnonce" value="([^"]+)"', html).group(1)
    fields = {'action': 'um_reject_membership', '_wpnonce': native_nonce, 'users[]': [fixture['accounts'][3]]}
    check(request(admin, BASE + 'wp-admin/users.php', fields)[0] == 403 and state(3) == 'pending', 'native UM bulk rejection cannot bypass individual reasons')
    fields['action'] = 'um_approve_membership'
    status, _, html = request(admin, BASE + 'wp-admin/users.php', fields)
    check(status == 200 and 'I confirm this review action' in html and state(3) == 'pending', 'native UM bulk approval also requires shared confirmation')
    # Missing profile is recoverable by an administrator while the company remains blocked.
    user_url = BASE + 'wp-admin/user-edit.php?user_id=' + str(fixture['accounts'][4])
    _, _, html = request(admin, user_url)
    check('Retry company setup' in html, 'missing-profile account exposes administrator retry')
    form = review_form(admin, [], 'retry', fixture['accounts'][4])
    _, _, html = request(admin, endpoint, dict(form, confirmed='1'))
    repaired = php('echo wp_json_encode(b2b_get_user_company_id(%d));' % fixture['accounts'][4])
    fixture['companies']['4'] = repaired
    check(repaired and state(4) == 'pending' and 'Review company details and history' in html, 'retry repairs profile without approving application')
    _, _, html = request(admin, BASE + 'wp-admin/admin.php?page=b2b-overview')
    check('awaiting review</a>' in html, 'overview links to awaiting-review queue')
finally:
    php('''
    if ('local' !== wp_get_environment_type()) { throw new RuntimeException('Local only'); }
    $f=json_decode(%s,true); global $wpdb; wp_set_current_user($f['admin']); require_once ABSPATH.'wp-admin/includes/user.php';
    foreach($f['accounts'] as $id) { $c=b2b_get_user_company_id($id); if($c) { wp_delete_post($c,true); } }
    foreach($f['users'] as $id) { $wpdb->delete(b2b_notification_table(),array('user_id'=>$id)); wp_delete_user($id); }
    echo 'true';
    ''' % json.dumps(json.dumps(fixture)))
