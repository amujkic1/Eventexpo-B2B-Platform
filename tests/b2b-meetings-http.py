"""Disposable HTTP workflows and repeated real concurrent acceptances. Run with local WordPress up."""
from concurrent.futures import ThreadPoolExecutor
from html import unescape
from pathlib import Path
import http.cookiejar
import json
import os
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
PASSWORD = 'Fixture-pass-' + secrets.token_hex(8)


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
    try:
        response = client.open(urllib.request.Request(url, data=urllib.parse.urlencode(data).encode() if data is not None else None), timeout=40)
    except urllib.error.HTTPError as error:
        response = error
    return response.status, response.geturl(), response.read().decode('utf-8-sig'), response.headers


def login(name):
    client = browser()
    request(client, BASE + 'wp-login.php')
    request(client, BASE + 'wp-login.php', {'log': 'ee-mtg-' + name + '-' + TOKEN, 'pwd': PASSWORD, 'testcookie': '1'})
    return client


def form(html, action=None):
    for content in re.findall(r'<form\b[^>]*>(.*?)</form>', html, re.S):
        fields = {unescape(n): unescape(v) for n, v in re.findall(r'<input[^>]*name="([^"]+)"[^>]*value="([^"]*)"', content)}
        if (action is None and 'b2b_send_meeting' in fields) or (action is not None and fields.get('meeting_action') == action):
            return fields
    raise AssertionError('Missing form: ' + str(action))


fixture = php('''
if ('local' !== wp_get_environment_type()) { throw new RuntimeException('Local only'); }
add_filter('pre_wp_mail', '__return_true');
$tag = %s; $password = %s; $out = array('users' => array(), 'companies' => array(), 'events' => array());
foreach (array('a','b','c','d','outsider','admin') as $name) {
    $user = wp_insert_user(array('user_login' => 'ee-mtg-' . $name . '-' . $tag, 'user_email' => 'ee-mtg-' . $name . '-' . $tag . '@example.com', 'user_pass' => $password, 'role' => 'admin' === $name ? 'administrator' : B2B_COMPANY_ROLE));
    update_user_meta($user, 'account_status', 'approved'); $out['users'][$name] = $user;
    if ('admin' !== $name) { update_user_meta($user, 'company_name', '=Meet ' . $name . ' ' . $tag); $out['companies'][$name] = b2b_create_company_after_registration($user); }
}
$day = (new DateTimeImmutable('+30 days', b2b_meeting_timezone()))->format('Y-m-d');
for ($i = 0; $i < 2; $i++) {
    $event = wp_insert_post(array('post_type' => 'event', 'post_status' => 'publish', 'post_title' => 'Meeting HTTP ' . $tag . ' ' . $i, 'post_content' => 'Description'));
    b2b_save_event_details_meta($event, array('short_description' => 'Meeting fixture', 'start_date' => $day, 'start_time' => '08:00', 'end_date' => $day, 'end_time' => '18:00', 'deadline_date' => $day, 'deadline_time' => '07:00', 'format' => 'hybrid', 'location' => 'Hall A', 'city' => 'Sarajevo', 'country' => 'Bosnia and Herzegovina', 'max_companies' => '', 'meetings_in_person' => true, 'meetings_online' => true, 'meeting_capacity' => '', 'meeting_intervals' => array(array('date' => $day, 'start' => '09:00', 'end' => '12:15'), array('date' => $day, 'start' => '14:00', 'end' => '16:00'))));
    foreach (array('a','b','c','d') as $name) { b2b_register_company_for_event($out['users'][$name], $event); }
    $out['events'][] = $event;
}
$event = $out['events'][0]; $out['event'] = $event;
$out['request'] = b2b_meeting_request_url($event, $out['companies']['b']);
$out['event_url'] = get_permalink($event); $out['participants'] = b2b_event_participants_url($event);
$out['mine'] = b2b_my_meetings_url(); $out['manage'] = b2b_get_admin_event_url($event, 'meetings');
$out['day'] = $day; $out['start'] = b2b_get_meeting_slots($event)[0]['start'];
echo wp_json_encode($out);
''' % (json.dumps(TOKEN), json.dumps(PASSWORD)))


def query(params):
    return fixture['mine'] + '?' + urllib.parse.urlencode(params)


def meeting_page(client, meeting_id):
    return request(client, query({'meeting': meeting_id}))[2]


def state(meeting_id):
    return php('echo wp_json_encode(b2b_get_meeting(%d));' % meeting_id)


def act(client, meeting_id, action, extra=None):
    fields = form(meeting_page(client, meeting_id), action)
    fields.update({'confirm': '1'})
    fields.update(extra or {})
    return request(client, BASE + 'wp-admin/admin-post.php', fields)


try:
    clients = {name: login(name) for name in fixture['users']}
    a, b, c, d, outsider, admin = (clients[n] for n in ('a','b','c','d','outsider','admin'))
    status, _, html, headers = request(a, fixture['request'])
    check(status == 200 and 'ee-meeting-summary' in html and 'Request a meeting with' in html and '500' in html, 'registered company opens mockup-based request form')
    check('no-cache' in headers.get('Cache-Control', ''), 'request form sends private no-cache headers')
    fields = form(html)
    fields.update({'type': 'in_person', 'slot': fixture['start'], 'message': 'A message that must be retained'})
    invalid = fields.copy(); invalid['slot'] = fixture['start'] + 60
    status, _, html, _ = request(a, fixture['request'], invalid)
    check('available event time slots' in html and 'A message that must be retained' in html, 'invalid slot shows a clear error and keeps typed message')
    bad_nonce = fields.copy(); bad_nonce['b2b_meeting_nonce'] = 'forged'
    check('Confirm this action' in request(a, fixture['request'], bad_nonce)[2], 'forged invitation nonce is refused')
    for client, label in ((outsider, 'unregistered company'), (admin, 'admin without a company')):
        check(request(client, fixture['request'])[0] == 403, label + ' cannot open request form')
        check(request(client, fixture['request'], fields)[0] == 403, label + ' cannot post request form')
    check('login' in request(browser(), fixture['request'])[1], 'guest request redirects to login')
    status, url, html, _ = request(a, fixture['request'], fields)
    meeting_id = int(urllib.parse.parse_qs(urllib.parse.urlparse(url).query)['meeting'][0])
    check(status == 200 and 'Invitation sent' in html and state(meeting_id)['status'] == 'pending', 'real invitation POST redirects to its meeting')
    check('meeting_action' not in meeting_page(outsider, meeting_id) and 'A message that must be retained' not in meeting_page(outsider, meeting_id), 'outsider direct meeting URL exposes neither message nor actions')
    forged = form(meeting_page(b, meeting_id), 'accept'); forged.update({'confirm': '1'})
    request(outsider, BASE + 'wp-admin/admin-post.php', forged)
    check(state(meeting_id)['status'] == 'pending', 'outsider replaying a valid participant action cannot accept')
    forged['b2b_meeting_nonce'] = 'forged'; request(b, BASE + 'wp-admin/admin-post.php', forged)
    check(state(meeting_id)['status'] == 'pending', 'recipient with forged nonce cannot accept')
    missing_confirmation = form(meeting_page(b, meeting_id), 'accept'); missing_confirmation.pop('confirm', None)
    request(b, BASE + 'wp-admin/admin-post.php', missing_confirmation)
    check(state(meeting_id)['status'] == 'pending', 'actions require explicit confirmation')
    check('Meeting updated' in act(b, meeting_id, 'accept')[2] and state(meeting_id)['status'] == 'accepted', 'recipient accepts through nonce-checked form')
    check('ee-meeting-calendar' in request(a, query({'tab':'confirmed','display':'calendar'}))[2], 'confirmed tab has a native weekly calendar')
    check(request(a, fixture['manage'])[0] == 403, 'companies cannot open admin workspace')
    _, _, admin_html, _ = request(admin, fixture['manage'] + '&meeting_status=accepted&meeting_type=in_person&meeting_page=1')
    export = unescape(re.search(r'href="([^"]*action=b2b_export_meetings[^"]*)"', admin_html).group(1))
    status, _, csv, headers = request(admin, export)
    check(status == 200 and 'text/csv' in headers.get('Content-Type','') and "'=Meet" in csv and 'A message that must be retained' in csv, 'admin CSV includes schedule and message with formula escaping')
    check(request(a, export)[0] == 403 and request(browser(), export)[0] == 403, 'company and guest cannot export meetings')
    fields_cancel = form(admin_html, 'cancel'); fields_cancel.update({'confirm':'1', 'value':'Admin schedule change'})
    _, cancel_url, cancel_html, _ = request(admin, BASE + 'wp-admin/admin-post.php', fields_cancel)
    cancel_query = urllib.parse.parse_qs(urllib.parse.urlparse(cancel_url).query)
    check(cancel_query['page'] == ['b2b-event-meetings'] and cancel_query['meeting_status'] == ['accepted'] and cancel_query['meeting_type'] == ['in_person'] and cancel_query['meeting_page'] == ['1'] and 'Meeting updated.' in cancel_html, 'admin cancellation returns to the same filtered WP Admin screen')
    check(state(meeting_id)['status'] == 'cancelled', 'admin cancels with a reason')
    # Online POST outside event dates.
    online_fields = form(request(a, fixture['request'])[2]); online_fields.update({'type':'online','date':fixture['day'], 'time':'19:00','message':'Online invitation'})
    _, url, _, _ = request(a, fixture['request'], online_fields)
    online_id = int(urllib.parse.parse_qs(urllib.parse.urlparse(url).query)['meeting'][0])
    act(b, online_id, 'accept'); act(a, online_id, 'link', {'value':'https://example.com/meeting'})
    check('https://example.com/meeting' in meeting_page(b, online_id), 'online invitation, acceptance and shared link work over HTTP')
    # Repeat two real acceptances at once: shared company across events, and independent pairs competing for capacity.
    for mode in ('company', 'capacity'):
        for run in range(3):
            ids = php('''
$u = %s; $c = %s; $events = %s; $start = %d;
add_filter('pre_wp_mail', '__return_true');
global $wpdb;
foreach ($events as $event) { $wpdb->query($wpdb->prepare('DELETE FROM ' . b2b_meeting_table() . ' WHERE event_id = %%d', $event)); update_post_meta($event, 'meeting_capacity', %s); }
$one = b2b_send_meeting_invitation($u->a, $events[0], $c->b, 'in_person', $start);
$two = b2b_send_meeting_invitation($u->c, $events[%d], $c->%s, 'in_person', $start);
if (is_wp_error($one) || is_wp_error($two)) { throw new RuntimeException('Fixture invitation failed'); }
echo wp_json_encode(array($one, $two));
''' % ('json_decode(' + json.dumps(json.dumps(fixture['users'])) + ')',
       'json_decode(' + json.dumps(json.dumps(fixture['companies'])) + ')',
       'json_decode(' + json.dumps(json.dumps(fixture['events'])) + ',true)', fixture['start'], "'1'" if mode == 'capacity' else "''", 0 if mode == 'capacity' else 1, 'd' if mode == 'capacity' else 'b'))
            receiver_two = d if mode == 'capacity' else login('b')
            forms = [(b, form(meeting_page(b, ids[0]), 'accept')), (receiver_two, form(meeting_page(receiver_two, ids[1]), 'accept'))]
            gate = threading.Barrier(2)
            def accept(pair):
                client, data = pair; data['confirm'] = '1'; gate.wait()
                return request(client, BASE + 'wp-admin/admin-post.php', data)
            with ThreadPoolExecutor(max_workers=2) as pool:
                list(pool.map(accept, forms))
            statuses = php('echo wp_json_encode(array_map(static function($id) { return b2b_get_meeting($id)->status; }, %s));' % ('json_decode(' + json.dumps(json.dumps(ids)) + ',true)'))
            check(sorted(statuses) == ['accepted','pending'], 'concurrent ' + mode + ' acceptance run ' + str(run + 1) + ' confirms exactly one')
    # Optional persistent fixture for browser review; cleanup still runs unless explicitly requested.
    if os.environ.get('B2B_KEEP_FIXTURE'):
        (ROOT / 'local/meetings-preview.json').write_text(json.dumps({**fixture, 'password':PASSWORD, 'token':TOKEN}))
        print('Preview fixture saved to local/meetings-preview.json', flush=True)
finally:
    if not os.environ.get('B2B_KEEP_FIXTURE'):
        php('''
if ('local' !== wp_get_environment_type()) { throw new RuntimeException('Local only'); }
global $wpdb; $events = %s; $companies = %s; $users = %s;
require_once ABSPATH . 'wp-admin/includes/user.php';
foreach ($events as $id) { $wpdb->delete(b2b_meeting_table(), array('event_id'=>$id)); $wpdb->delete(b2b_interval_table(), array('event_id'=>$id)); $wpdb->delete(b2b_company_registration_table(), array('event_id'=>$id)); wp_delete_post($id,true); }
foreach ($companies as $id) { wp_delete_post($id,true); }
foreach ($users as $id) { wp_delete_user($id); }
echo 'true';
''' % tuple('json_decode(' + json.dumps(json.dumps(list(v.values()) if isinstance(v,dict) else v)) + ',true)' for v in (fixture['events'], fixture['companies'], fixture['users'])))
