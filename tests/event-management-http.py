"""Local HTTP regression checks for the administrator-only cleanup."""
from html.parser import HTMLParser
from pathlib import Path
import base64
import http.cookiejar
import json
import re
import secrets
import subprocess
import urllib.error
import urllib.parse
import urllib.request

ROOT = Path(__file__).resolve().parents[1]


def php(code):
    result = subprocess.run([str(ROOT / 'local/wp.sh'), 'eval-file', '-'], cwd=ROOT,
                            input='<?php\n' + code, text=True, capture_output=True, check=True)
    return json.loads(result.stdout)


class Forms(HTMLParser):
    def __init__(self, html):
        super().__init__()
        self.forms = []
        self.current = None
        self.textarea = None
        self.select = None
        self.feed(html)

    def handle_starttag(self, tag, attrs):
        attrs = dict(attrs)
        if tag == 'form':
            self.current = {}
            self.forms.append(self.current)
        if self.current is None:
            return
        if tag in ('input', 'button') and attrs.get('name') and attrs.get('type') not in ('file', 'checkbox', 'radio'):
            self.current[attrs['name']] = attrs.get('value', '')
        if tag == 'textarea':
            self.textarea = attrs['name']
            self.current[self.textarea] = ''
        if tag == 'select':
            self.select = attrs['name']
            self.current[self.select] = ''
        if tag == 'option' and self.select and 'selected' in attrs:
            self.current[self.select] = attrs.get('value', '')

    def handle_data(self, data):
        if self.textarea and self.current is not None:
            self.current[self.textarea] += data

    def handle_endtag(self, tag):
        if tag == 'form':
            self.current = None
        if tag == 'textarea':
            self.textarea = None
        if tag == 'select':
            self.select = None


def browser():
    return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))


def request(client, url, data=None, headers=None):
    payload = data if isinstance(data, bytes) else (urllib.parse.urlencode(data).encode() if data is not None else None)
    req = urllib.request.Request(url, data=payload, headers=headers or {})
    try:
        response = client.open(req, timeout=30)
    except urllib.error.HTTPError as error:
        response = error
    return response.status, response.geturl(), response.read().decode()


def form_with(html, key):
    return next(form for form in Forms(html).forms if key in form)


token = secrets.token_hex(6)
password = secrets.token_urlsafe(24)
fixture = php('''
if ('local' !== wp_get_environment_type()) { throw new RuntimeException('Local tests only'); }
$owner=wp_insert_user(array('user_login'=>%s,'user_email'=>%s,'user_pass'=>%s,'role'=>'subscriber'));
$admin=wp_insert_user(array('user_login'=>%s,'user_email'=>%s,'user_pass'=>%s,'role'=>'administrator'));
if (is_wp_error($owner) || is_wp_error($admin)) { throw new RuntimeException('Fixture users failed'); }
update_user_meta($owner,'company_name',%s);
$company=b2b_create_company_after_registration($owner,array());
$foreign_company=wp_insert_post(array('post_type'=>'company','post_status'=>'publish','post_title'=>%s,'post_author'=>$admin));
$event=wp_insert_post(array('post_type'=>'event','post_status'=>'publish','post_title'=>%s,'post_author'=>$admin));
update_post_meta($event,'organizer_company_id',$company);
update_post_meta($foreign_company,'email',%s);
wp_set_current_user($admin);
$identity=b2b_attendee_email_field_name($event);
$registration=b2b_save_unique_registration($event,array($identity=>%s));
if (is_wp_error($registration)) { throw new RuntimeException('Legacy registration fixture failed'); }
$legacy_page=wp_insert_post(array('post_type'=>'page','post_status'=>'publish','post_title'=>'Old admin custom slug '.wp_generate_uuid4(),'post_content'=>'Private admin content [b2b_manage_event]'));
$escaped_page=wp_insert_post(array('post_type'=>'page','post_status'=>'publish','post_title'=>'Escaped admin shortcode '.wp_generate_uuid4(),'post_content'=>'[[b2b_manage_event]]'));
$directory=wp_insert_post(array('post_type'=>'page','post_status'=>'publish','post_title'=>'Retired directory fixture','post_name'=>%s,'post_content'=>'[b2b_companies_directory]'));
wp_set_current_user(0);
echo wp_json_encode(array('owner'=>$owner,'admin'=>$admin,'company'=>$company,'foreign_company'=>$foreign_company,'event'=>$event,'registration'=>$registration,'identity'=>$identity,'directory'=>$directory,
 'legacy_page'=>$legacy_page,'legacy_url'=>get_permalink($legacy_page),'escaped_page'=>$escaped_page,'escaped_url'=>get_permalink($escaped_page),'directory_url'=>get_permalink($directory),'company_slug'=>get_post_field('post_name',$foreign_company),
 'home'=>home_url('/'),'login'=>wp_login_url(),'profile'=>b2b_page_url('b2b_my_company','my-company'),
 'events'=>home_url('/manage-event/'),'company_events'=>b2b_page_url('b2b_events','events'),
 'public'=>get_permalink($event),'um_login'=>um_get_core_page('login'),
 'event_type'=>(int)get_terms(array('taxonomy'=>'event_type','hide_empty'=>false,'number'=>1,'fields'=>'ids'))[0],'manage'=>b2b_get_manage_event_url($event),
 'fields'=>b2b_get_admin_event_url($event,'fields'),'historical'=>b2b_get_admin_event_url($event,'historical'),'meetings'=>b2b_get_admin_event_url($event,'meetings'),
 'legacy_nonce'=>wp_create_nonce('b2b_submit_registration_'.$event)));
''' % tuple(json.dumps(v) for v in (
    'ee-cleanup-' + token, 'ee-cleanup-' + token + '@example.com', password,
    'ee-admin-' + token, 'ee-admin-' + token + '@example.com', password,
    'Own Company ' + token, 'Private Company ' + token, 'Cleanup Event ' + token, 'private-' + token + '@example.com',
    'attendee-' + token + '@example.com', 'retired-directory-' + token)))

try:
    anonymous, owner, admin = browser(), browser(), browser()
    for client, login in [(owner, 'ee-cleanup-' + token), (admin, 'ee-admin-' + token)]:
        request(client, fixture['login'])
        request(client, fixture['login'], {'log': login, 'pwd': password, 'testcookie': '1'})

    # Keep the profile persistence and real media-upload regression checks.
    status, _, html = request(owner, fixture['profile'])
    assert status == 200 and 'View public profile' not in html
    profile = form_with(html, 'b2b_company_nonce')
    _, _, html = request(owner, fixture['profile'], dict(profile, company_description='Preserved description'))
    assert 'Company profile updated successfully.' in html
    assert php('echo wp_json_encode(get_post_field("post_content",%d));' % fixture['company']) == 'Preserved description'
    boundary = 'ee-upload-' + token
    parts = []
    for key, value in form_with(html, 'b2b_company_nonce').items():
        parts.append(('--' + boundary + '\r\nContent-Disposition: form-data; name="' + key + '"\r\n\r\n' + value + '\r\n').encode())
    parts.append(('--' + boundary + '\r\nContent-Disposition: form-data; name="company_logo"; filename="fixture.gif"\r\nContent-Type: image/gif\r\n\r\n').encode())
    parts.append(base64.b64decode('R0lGODlhAQABAIAAAAAAAP///ywAAAAAAQABAAACAUwAOw=='))
    parts.append(('\r\n--' + boundary + '--\r\n').encode())
    _, _, html = request(owner, fixture['profile'], b''.join(parts), {'Content-Type': 'multipart/form-data; boundary=' + boundary})
    assert 'Company profile updated successfully.' in html
    assert php('echo wp_json_encode((bool)get_post_thumbnail_id(%d));' % fixture['company'])
    print('PASS: company owner can save their profile and upload a logo without public-profile links')

    status, _, html = request(owner, fixture['company_events'])
    assert status == 200 and 'Profile completeness' not in html and '>Dashboard</a>' not in html
    assert 'Event administration' not in html and 'View public profile' not in html
    for client in [anonymous, owner]:
        for url in [fixture['events'], fixture['legacy_url']]:
            status, _, html = request(client, url)
            assert status == 403 and 'Registration form' not in html and 'attendee-' + token not in html
    print('PASS: Events contains no organizer tools; guests and companies cannot open event management')

    before = php('echo wp_json_encode(wp_count_posts("event"));')
    for client in [anonymous, owner, admin]:
        for action in ['b2b_create_event', 'b2b_submit_event', 'b2b_save_event']:
            request(client, fixture['manage'], {action: '1', 'event_title': 'FORGED EVENT', 'end_date': '1990-01-01'})
    assert php('echo wp_json_encode(wp_count_posts("event"));') == before
    assert php('echo wp_json_encode(array(get_the_title(%d),get_post_status(%d)));' % (fixture['event'], fixture['event'])) == ['Cleanup Event ' + token, 'publish']
    print('PASS: retired create, submit and frontend detail POSTs have no effect, including for administrators')

    # Valid old nonces must not revive the retired anonymous registration endpoint.
    from concurrent.futures import ThreadPoolExecutor
    legacy = {'b2b_submit_registration': '1', 'b2b_registration_event_id': fixture['event'],
              'b2b_registration_submit_nonce': fixture['legacy_nonce'], fixture['identity']: 'forged-' + token + '@example.com'}
    # Guests are sent to log in (PRD §9.1); replay the old form as a signed-in company.
    status, url, html = request(anonymous, fixture['public'], legacy)
    assert url.startswith(fixture['um_login']) and 'Cleanup Event ' + token not in html
    def old_submit(_):
        return request(owner, fixture['public'], legacy)
    with ThreadPoolExecutor(max_workers=8) as pool:
        results = list(pool.map(old_submit, range(8)))
    for status, _, html in results:
        assert status == 200 and 'b2b_submit_registration' not in html and 'Registration submitted successfully.' not in html
        assert 'Registration is not open for this event.' in html
        assert 'Private Company ' + token not in html
    assert php('echo wp_json_encode(b2b_get_event_registrations(%d)["total"]);' % fixture['event']) == 0  # CLI is a guest.
    count = php('''
    global $wpdb; $id=%d;
    echo wp_json_encode(array(
      (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $wpdb->posts p JOIN $wpdb->postmeta m ON m.post_id=p.ID WHERE p.post_type='event_registration' AND m.meta_key='event_id' AND m.meta_value=%%d",$id)),
      (int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM '.b2b_email_table().' WHERE event_id=%%d',$id))));
    ''' % fixture['event'])
    assert count == [1, 1]
    print('PASS: a guest is sent to log in, and eight concurrent signed-in legacy submissions create no registrations or email claims')

    for client in [anonymous, owner]:
        for path in ['?post_type=company&p=' + str(fixture['foreign_company']), 'companies/' + fixture['company_slug'] + '/',
                     '?s=' + token, '?feed=rss2&post_type=company', '?taxonomy=industry&term=technology',
                     'wp-json/wp/v2/company', 'wp-json/wp/v2/company/' + str(fixture['foreign_company']),
                     'wp-json/wp/v2/search?search=' + token, 'wp-sitemap-posts-company-1.xml']:
            status, _, html = request(client, fixture['home'] + path)
            assert 'Private Company ' + token not in html and 'private-' + token + '@example.com' not in html, (path, status, html[max(0, html.find('Private Company ' + token)-160):html.find('Private Company ' + token)+200])
            if path.startswith('wp-json/wp/v2/company'):
                assert status == 404, path
        status, _, html = request(client, fixture['directory_url'])
        assert status == 410 and 'The company directory is no longer available.' in html
        assert '[b2b_companies_directory]' not in html and 'Private Company ' + token not in html
    print('PASS: direct company URLs, REST, search, feeds, sitemaps and the retired directory expose no company profiles')

    status, admin_url, html = request(admin, fixture['manage'])
    assert status == 200, (status, admin_url, html[-1800:])
    assert 'Registered companies' in html and 'Historical registrations' in html and 'Registration form' in html and 'Edit event' in html
    assert re.search(r'<li[^>]*class="[^"]*wp-has-current-submenu[^"]*"[^>]*id="toplevel_page_b2b-overview"', html)
    assert 'wp-admin' in fixture['manage'] and 'eventexpo-admin-css' in html and 'eventexpo-b2b-css' not in html
    assert 'Event administration' not in request(admin, fixture['company_events'])[2]
    assert request(owner, fixture['manage'])[0] == 403
    assert request(anonymous, fixture['manage'])[1].startswith(fixture['login'])
    assert request(admin, fixture['events'])[1].startswith(fixture['home'] + 'wp-admin/edit.php?post_type=event')
    assert request(admin, fixture['events'] + '?event_id=' + str(fixture['event']))[1] == fixture['manage']
    assert request(admin, fixture['events'] + '?event_id=999999999')[0] == 404
    assert request(admin, fixture['events'] + '?event_id[]=1')[0] == 404
    assert request(admin, fixture['events'], {'b2b_field_action':'add'})[0] == 405
    assert request(admin, fixture['home'] + 'wp-admin/admin.php?page=b2b-event-registrations&event_id=999999999')[0] == 404
    assert request(admin, fixture['legacy_url'] + '?event_id=' + str(fixture['event']))[1] == fixture['manage']
    assert request(admin, fixture['legacy_url'], {'b2b_field_action':'add'})[0] == 405
    assert request(anonymous, fixture['escaped_url'])[0] == 200
    filtered = fixture['manage'] + '&company_status=all'
    get_form = form_with(request(admin, filtered)[2], 'company_status')
    assert get_form['page'] == 'b2b-event-registrations' and get_form['section'] == 'companies' and get_form['company_status'] == 'all'
    print('PASS: native admin screens, styles, permissions, filter routes and retired URL redirects work')
    _, _, html = request(admin, fixture['fields'])
    assert 'b2b_save_event' not in html and 'b2b_submit_event' not in html
    # Select the add form explicitly; the system email also has an edit form.
    add = next(f for f in Forms(html).forms if f.get('b2b_field_action') == 'add')
    _, _, html = request(admin, fixture['fields'], dict(add, field_label='Admin-only field', field_type='text'))
    assert 'Registration field added successfully.' in html
    edit = next(f for f in Forms(html).forms if f.get('b2b_field_action') == 'edit' and f.get('field_label') == 'Admin-only field')
    fields_before = php('echo wp_json_encode(get_post_meta(%d,"registration_fields",true));' % fixture['event'])
    request(owner, fixture['fields'], dict(edit, field_label='FORGED FIELD'))
    assert php('echo wp_json_encode(get_post_meta(%d,"registration_fields",true));' % fixture['event']) == fields_before
    invalid_html = request(admin, fixture['fields'], dict(edit, field_label='Retained invalid field label', b2b_field_nonce='invalid'))[2]
    assert 'Security check failed.' in invalid_html and 'value="Retained invalid field label"' in invalid_html
    assert php('echo wp_json_encode(get_post_meta(%d,"registration_fields",true));' % fixture['event']) == fields_before
    _, _, html = request(admin, fixture['fields'], dict(edit, field_label='Renamed admin field'))
    assert 'Registration field updated successfully.' in html
    delete = next(f for f in Forms(html).forms if f.get('b2b_field_action') == 'delete' and f.get('field_name') == edit['field_name'])
    assert 'Registration field deleted.' in request(admin, fixture['fields'], dict(delete, confirm_delete='1'))[2]
    print('PASS: only administrator can add, edit and delete fields; nonce protection remains active')

    history_url = fixture['historical'] + '&registration_search=attendee-' + token + '&registration_status=pending&registration_page=1'
    _, _, html = request(admin, history_url)
    history_filter = form_with(html, 'registration_search')
    assert history_filter['page'] == 'b2b-event-registrations' and history_filter['section'] == 'historical'
    approve = next(f for f in Forms(html).forms if f.get('new_status') == 'approved')
    request(owner, fixture['historical'], approve)
    assert php('echo wp_json_encode(get_post_meta(%d,"registration_status",true));' % fixture['registration']) == 'pending'
    assert 'Security check failed.' in request(admin, fixture['historical'], dict(approve, b2b_status_nonce='invalid'))[2]
    _, result_url, result_html = request(admin, history_url, approve)
    assert 'Registration status updated successfully.' in result_html
    assert 'registration_search=attendee-' + token in result_url and 'registration_status=pending' in result_url
    assert 'Registration status updated successfully.' in request(admin, result_url)[2]
    assert php('echo wp_json_encode(get_post_meta(%d,"registration_status",true));' % fixture['registration']) == 'approved'
    print('PASS: administrator can review and change historical registrations; company cannot replay an admin action')

    for client in [owner, admin]:
        status, _, nonce = request(client, fixture['home'] + 'wp-admin/admin-ajax.php?action=rest-nonce')
        assert status == 200 and nonce.strip()
        status, _, html = request(client, fixture['home'] + 'wp-json/wp/v2/event',
                                  {'title': 'REST cleanup ' + token, 'status': 'draft'}, {'X-WP-Nonce': nonce.strip()})
        # Events have no REST routes; administrators edit them in WP Admin.
        assert status == 404, (client is admin, status)
    print('PASS: the events REST route does not exist, so no one can create events through the API')

    # Test the existing WP Admin meta-box save rather than an obsolete frontend form.
    edit_url = fixture['home'] + 'wp-admin/post.php?post=' + str(fixture['event']) + '&action=edit'
    status, _, html = request(admin, edit_url)
    assert status == 200 and 'Manage historical registrations and registration fields' in html
    loader = re.search(r'var _wpMetaBoxUrl = (".*?");', html)
    if loader:
        # Follow the same native meta-box loader URL used by the block editor.
        status, _, html = request(admin, json.loads(loader.group(1)))
        assert status == 200
    native = form_with(html, 'b2b_event_details_nonce')
    payload = {key: native[key] for key in ['_wpnonce', 'b2b_event_details_nonce']}
    payload.update(action='editpost', post_ID=str(fixture['event']), post_type='event', post_status='publish',
                   post_title='Cleanup Event ' + token, content='Detailed description', short_description='Summary',
                   start_date='2030-06-01', start_time='09:00', end_date='2030-06-02', end_time='17:00',
                   deadline_date='2030-05-25', deadline_time='12:00', event_format='in_person', location='Hall',
                   city='Mostar', country='Bosnia and Herzegovina', organizer_company_id='999999')
    payload['tax_input[event_type][]'] = str(fixture['event_type'])
    save_status, save_url, save_html = request(admin, fixture['home'] + 'wp-admin/post.php', payload)
    saved = php('echo wp_json_encode(array(get_post_meta(%d,"city",true),(int)get_post_meta(%d,"organizer_company_id",true)));' % (fixture['event'], fixture['event']))
    assert saved == ['Mostar', fixture['company']], (saved, save_status, save_url, save_html[-1800:])
    print('PASS: native WP Admin saves event details and preserves historical organizer metadata')
finally:
    php('''
    require_once ABSPATH.'wp-admin/includes/user.php';
    foreach(array(__ADMIN_LEGACY_IDS__) as $id) {wp_delete_post($id,true);}
    wp_delete_post(%d,true);
    global $wpdb; $wpdb->delete(b2b_email_table(),array('event_id'=>%d),array('%%d'));
    wp_delete_post(%d,true); wp_delete_post(%d,true);
    foreach(get_posts(array('post_type'=>'attachment','post_status'=>'inherit','post_parent'=>%d,'posts_per_page'=>-1)) as $attachment) {wp_delete_attachment($attachment->ID,true);}
    wp_delete_post(%d,true); wp_delete_post(%d,true); wp_delete_user(%d); wp_delete_user(%d); echo 'true';
    '''.replace('__ADMIN_LEGACY_IDS__', str(fixture['legacy_page']) + ',' + str(fixture['escaped_page'])) % (fixture['registration'], fixture['event'], fixture['event'], fixture['directory'], fixture['company'], fixture['company'], fixture['foreign_company'], fixture['owner'], fixture['admin']))
    print('PASS: disposable HTTP fixtures removed')
