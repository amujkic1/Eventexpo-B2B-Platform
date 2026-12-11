"""Local HTTP regression checks for all four administration portal phases."""
from html import unescape
from pathlib import Path
import http.cookiejar
import itertools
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
    result = subprocess.run([str(ROOT / 'local/wp.sh'), 'eval-file', '-'], cwd=ROOT,
                            input='<?php\n' + code, text=True, capture_output=True, check=True)
    return json.loads(result.stdout)


def check(ok, label):
    if not ok:
        raise AssertionError(label)
    print('PASS:', label, flush=True)


def browser():
    return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))


def request(client, url, data=None):
    body = urllib.parse.urlencode(data, doseq=True).encode() if data is not None else None
    try:
        response = client.open(urllib.request.Request(url, data=body), timeout=30)
    except urllib.error.HTTPError as error:
        response = error
    return response.status, response.geturl(), response.read().decode('utf-8-sig')


def login(user):
    client = browser()
    request(client, BASE + 'wp-login.php')
    response = request(client, BASE + 'wp-login.php', {'log': user, 'pwd': PASSWORD, 'testcookie': '1'})
    return client, response


def rows(html):
    return [int(v) for v in re.findall(r'<tr id="post-(\d+)"', html)]


def action_form(client, ids, action):
    url = BASE + 'wp-admin/admin.php?' + urllib.parse.urlencode({'page': 'b2b-company-access', 'companies': ','.join(map(str, ids)), 'access': action})
    status, _, html = request(client, url)
    check(status == 200 and 'I confirm this account change' in html, action + ' opens an explicit confirmation screen')
    return {unescape(n): unescape(v) for n, v in re.findall(r'<input[^>]*name="([^"]+)"[^>]*value="([^"]*)"', html) if n in ('action', 'companies', 'access', '_wpnonce')}


fixture = php('''
if ('local' !== wp_get_environment_type()) { throw new RuntimeException('Local only'); }
$t=%s; $p=%s; add_filter('pre_wp_mail','__return_true');
$admin=wp_insert_user(array('user_login'=>'ee-adminhttp-admin-'.$t,'user_email'=>'ee-adminhttp-admin-'.$t.'@example.com','user_pass'=>$p,'role'=>'administrator'));
wp_set_current_user($admin);
$f=array('users'=>array($admin),'companies'=>array(),'items'=>array(),'events'=>array(),'terms'=>array());
for($i=0;$i<2;$i++) { $f['terms'][]=(int)wp_insert_term('Admin industry '.$t.' '.$i,'industry')['term_id']; }
for($i=0;$i<24;$i++) {
 $u=wp_insert_user(array('user_login'=>'ee-adminhttp-'.$i.'-'.$t,'user_email'=>'ee-adminhttp-'.$i.'-'.$t.'@example.com','user_pass'=>$p,'role'=>B2B_COMPANY_ROLE,'user_registered'=>gmdate('Y-m-d H:i:s',time()-($i+1)*DAY_IN_SECONDS)));
 update_user_meta($u,'account_status',($i%%4===1?'awaiting_email_confirmation':'approved')); update_user_meta($u,'company_name','AdminHTTP '.$t.' '.sprintf('%%02d',$i));
 $c=b2b_create_company_after_registration($u); $country=$i%%2?'Germany':'Bosnia and Herzegovina'; update_post_meta($c,'country',$country); wp_set_object_terms($c,array($f['terms'][$i%%3===0?0:1]),'industry');
 if($i%%4===2) { b2b_set_company_access($c,true,'Fixture'); }
 $f['users'][]=$u; $f['companies'][]=$c; $f['items'][]=array('id'=>$c,'user'=>$u,'country'=>$country,'status'=>b2b_company_account_status($c),'industry'=>$f['terms'][$i%%3===0?0:1]);
}
$f['orphan']=wp_insert_post(array('post_type'=>'company','post_status'=>'publish','post_title'=>'AdminHTTP '.$t.' orphan','post_author'=>$admin)); $f['companies'][]=$f['orphan'];
// Full profile and 21 event registrations exercise read-only detail and Show all.
$a=$f['companies'][0];
foreach(array('city'=>'Sarajevo','address'=>'Profile address '.$t,'website'=>'https://example.com','email'=>'private-'.$t.'@example.com','phone'=>'+38733000000','tax_id'=>'TAX'.$t,'products_services'=>'Products '.$t,'business_activities'=>'Activities '.$t) as $k=>$v) { update_post_meta($a,$k,$v); }
for($i=0;$i<21;$i++) {
 $d=(new DateTimeImmutable('now',wp_timezone()))->modify('+'.(30+$i).' days')->setTime(10,0);
 $e=wp_insert_post(array('post_type'=>'event','post_status'=>'publish','post_title'=>'AdminHTTP event '.$t.' '.$i,'post_content'=>'Details'));
 b2b_save_event_details_meta($e,array('short_description'=>'Summary','start_date'=>$d->format('Y-m-d'),'start_time'=>'10:00','end_date'=>$d->format('Y-m-d'),'end_time'=>'18:00','deadline_date'=>$d->modify('-1 day')->format('Y-m-d'),'deadline_time'=>'10:00','format'=>'online','location'=>'','city'=>'','country'=>'','max_companies'=>'','meetings_in_person'=>false,'meetings_online'=>true));
 b2b_register_company_for_event($f['users'][1],$e); $f['events'][]=$e;
}
$f['event']=$f['events'][0]; b2b_register_company_for_event($f['users'][4],$f['event']);
$start=(new DateTimeImmutable('+20 days',b2b_meeting_timezone()))->setTime(10,0)->getTimestamp();
$m=b2b_send_meeting_invitation($f['users'][1],$f['event'],$f['companies'][3],'online',$start); b2b_act_on_meeting($f['users'][4],$m,'accept'); $f['meeting']=$m;
$f['event_url']=get_permalink($f['event']); $f['participants']=b2b_event_participants_url($f['event']); $f['manage']=b2b_get_manage_event_url($f['event']);
echo wp_json_encode($f);
''' % (json.dumps(TOKEN), json.dumps(PASSWORD)))

try:
    admin, response = login('ee-adminhttp-admin-' + TOKEN)
    check('page=b2b-overview' in response[1] and 'Registered companies' in response[2], 'administrators land on EventExpo overview after login')
    listing = BASE + 'wp-admin/edit.php?post_type=company&s=' + TOKEN
    _, _, html = request(admin, listing)
    check(len(rows(html)) == 20 and 'EventExpo' in html and 'Landing page' in html and 'Account status' in html, 'company list shows 20 rows and the unified EventExpo menu')
    _, _, second = request(admin, listing + '&paged=2')
    check(len(rows(second)) == 5 and set(rows(html)).isdisjoint(rows(second)), 'company paging keeps every company including unlinked old records')
    check(rows(html) == [fixture['orphan']] + fixture['companies'][:19], 'default company ordering uses newest account signup first')
    # All seven nonempty combinations of the three filters, alongside company-name search.
    filters = {'b2b_country': 'Bosnia and Herzegovina', 'b2b_account_status': 'active', 'b2b_industry': str(fixture['terms'][0])}
    fields = {'b2b_country': 'country', 'b2b_account_status': 'status', 'b2b_industry': 'industry'}
    for size in range(1, 4):
        for keys in itertools.combinations(filters, size):
            query = {k: filters[k] for k in keys}
            expected = {x['id'] for x in fixture['items'] if all(str(x[fields[k]]) == query[k] for k in keys)}
            _, url, html = request(admin, listing + '&' + urllib.parse.urlencode(query))
            check(set(rows(html)) == expected and all(k in url for k in keys), 'bookmarkable filters combine with search: ' + ', '.join(keys))
    for orderby, direction, expected in (
        ('title', 'asc', fixture['companies'][:20]),
        ('registered', 'asc', list(reversed(fixture['companies'][:24]))[:20]),
    ):
        _, _, html = request(admin, listing + '&orderby=' + orderby + '&order=' + direction + '&b2b_account_status=' + ('' if orderby == 'title' else 'active'))
        actual = rows(html)
        if orderby == 'registered':
            expected = [x['id'] for x in reversed(fixture['items']) if x['status'] == 'active']
        check(actual == expected, orderby + ' sorting follows requested direction')
    _, _, html = request(admin, listing + '&orderby=country&order=asc&b2b_country=Germany')
    check(set(rows(html)) == {x['id'] for x in fixture['items'] if x['country'] == 'Germany'}, 'country sorting preserves filtered results')
    _, _, html = request(admin, listing + '&orderby=country&order=asc')
    countries = {x['id']: x['country'] for x in fixture['items']}
    country_order = [countries.get(v, '') for v in rows(html)]
    check(country_order == sorted(country_order), 'country sorting orders different countries and includes empty legacy values')
    _, _, html = request(admin, listing + '&b2b_account_status=no_account')
    check(rows(html) == [fixture['orphan']] and 'No account' in html, 'No account filter finds unlinked legacy companies')
    ca, cb = fixture['companies'][0], fixture['companies'][3]
    detail = BASE + 'wp-admin/post.php?post=' + str(ca) + '&action=edit'
    _, _, html = request(admin, detail)
    check(all(v in html for v in ('Profile address ' + TOKEN, 'private-' + TOKEN + '@example.com', 'Products ' + TOKEN, 'Activities ' + TOKEN, 'TAX' + TOKEN, 'Show all (21)', 'Confirmed meetings')), 'company detail shows profile fields, account and first 20 events with Show all')
    check('name="content"' not in html and 'id="publish"' not in html, 'company profile details are read only in WP Admin')
    _, _, html = request(admin, detail + '&show_all_events=1')
    check(html.count('AdminHTTP event ' + TOKEN) == 21, 'Show all displays every company registration')
    company, _ = login('ee-adminhttp-0-' + TOKEN)
    beta, _ = login('ee-adminhttp-3-' + TOKEN)
    for path in ('wp-admin/admin.php?page=b2b-overview', 'wp-admin/edit.php?post_type=company', 'wp-admin/post.php?post=' + str(ca) + '&action=edit'):
        status, url, html = request(company, BASE + path)
        check(status == 403 or '/wp-admin/' not in url, 'company cannot open ' + path.split('?')[0])
        check('Profile address ' + TOKEN not in html and 'Confirmed B2B meetings' not in html, 'admin-only data stays private')
    form = action_form(admin, [ca], 'deactivate')
    endpoint = BASE + 'wp-admin/admin-post.php'
    check(request(admin, endpoint, dict(form, _wpnonce='invalid', confirmed='1'))[0] == 403, 'forged status POST is refused')
    check(request(admin, endpoint, form)[0] == 403, 'status POST without explicit confirmation is refused')
    check(request(company, endpoint, dict(form, confirmed='1'))[0] in (400, 403), 'company cannot replay administrator action')
    _, _, html = request(admin, endpoint, dict(form, confirmed='1', reason='HTTP reason ' + TOKEN))
    check('HTTP reason ' + TOKEN in html and 'Deactivated' in html and 'Paused' in html, 'confirmed deactivation shows history, account status and paused events')
    status, _, _ = request(beta, fixture['event_url'] + '?participant=' + str(ca))
    check(status == 404, 'deactivated participant direct link answers 404')
    _, _, html = request(beta, fixture['participants'])
    check('AdminHTTP ' + TOKEN + ' 00' not in html, 'deactivated company disappears from participant list')
    _, url, _ = request(company, fixture['participants'])
    check('/login' in url, 'existing company session ends immediately')
    _, response = login('ee-adminhttp-0-' + TOKEN)
    check('/wp-login.php' in response[1] or 'deactivated' in response[2].lower(), 'deactivated account cannot log in again')
    check(php('echo wp_json_encode(b2b_get_meeting(%d)->status);' % fixture['meeting']) == 'cancelled', 'HTTP deactivation cancels confirmed meeting')
    _, _, html = request(admin, fixture['manage'] + '&company_status=paused')
    check('Paused' in html and 'AdminHTTP ' + TOKEN + ' 00' in html, 'event workspace can filter paused registrations')
    form = action_form(admin, [ca], 'reactivate')
    request(admin, endpoint, dict(form, confirmed='1'))
    company, response = login('ee-adminhttp-0-' + TOKEN)
    check('/wp-admin/' not in response[1] and request(company, fixture['participants'])[0] == 200, 'reactivation restores login, company dashboard and event participation')
    # Native saves respect the read-only admin detail contract.
    _, _, native_html = request(admin, detail)
    native_nonce = re.search(r'id="_wpnonce" name="_wpnonce" value="([^"]+)"', native_html).group(1)
    check(request(admin, BASE + 'wp-admin/post.php', {'action': 'editpost', 'post_ID': ca, 'post_type': 'company', '_wpnonce': native_nonce, 'post_title': 'Forged edit'})[0] == 403, 'native company editor POST cannot modify read-only details')
    # Bulk list actions lead to the same confirmation screen and service.
    _, _, html = request(admin, listing)
    nonce = re.search(r'id="_wpnonce" name="_wpnonce" value="([^"]+)"', html).group(1)
    bulk_ids = [fixture['companies'][4], fixture['companies'][7]]
    status, url, html = request(admin, BASE + 'wp-admin/edit.php', {'post_type': 'company', 'action': 'b2b_deactivate', '_wpnonce': nonce, 'post[]': bulk_ids})
    check(status == 200 and 'I confirm this account change' in html and all(str(v) in url for v in bulk_ids), 'bulk deactivation opens shared confirmation for selected companies')
    form = action_form(admin, bulk_ids, 'deactivate')
    request(admin, endpoint, dict(form, confirmed='1'))
    statuses = php('echo wp_json_encode(array_map("b2b_company_account_status",json_decode(%s,true)));' % json.dumps(json.dumps(bulk_ids)))
    check(statuses == ['deactivated', 'deactivated'], 'bulk confirmation deactivates both selected companies')
    started = time.perf_counter()
    status, _, html = request(admin, BASE + 'wp-admin/admin.php?page=b2b-overview')
    check(status == 200 and all(s in html for s in ('Registered companies', 'Upcoming events', 'Event registrations', 'Confirmed B2B meetings', 'Next events')), 'overview renders four figures and next events')
    print('Overview HTTP time: %.3fs' % (time.perf_counter() - started), flush=True)
finally:
    php('''
    if ('local' !== wp_get_environment_type()) { throw new RuntimeException('Local only'); }
    $f=json_decode(%s,true); global $wpdb; wp_set_current_user($f['users'][0]); require_once ABSPATH.'wp-admin/includes/user.php';
    foreach($f['events'] as $id) { $wpdb->delete(b2b_meeting_table(),array('event_id'=>$id)); $wpdb->delete(b2b_interval_table(),array('event_id'=>$id)); $wpdb->delete(b2b_company_registration_table(),array('event_id'=>$id)); wp_delete_post($id,true); }
    foreach($f['companies'] as $id) { wp_delete_post($id,true); }
    foreach($f['users'] as $id) { $wpdb->delete(b2b_notification_table(),array('user_id'=>$id)); wp_delete_user($id); }
    foreach($f['terms'] as $id) { wp_delete_term($id,'industry'); }
    echo 'true';
    ''' % json.dumps(json.dumps(fixture)))
