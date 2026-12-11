"""Disposable 1,000-company / 5,000-meeting overview load and count check."""
from pathlib import Path
import http.cookiejar
import json
import re
import secrets
import subprocess
import time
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


fixture = php('''
if ('local' !== wp_get_environment_type()) { throw new RuntimeException('Local only'); }
global $wpdb; add_filter('pre_wp_mail','__return_true'); $tag=%s;
$admin=wp_insert_user(array('user_login'=>'ee-adminload-'.$tag,'user_email'=>'ee-adminload-'.$tag.'@example.com','user_pass'=>%s,'role'=>'administrator'));
$f=array('admin'=>$admin,'users'=>array(),'companies'=>array(),'events'=>array());
for($i=0;$i<5;$i++) {
 $id=wp_insert_post(array('post_type'=>'event','post_status'=>'publish','post_title'=>'Admin load '.$tag.' '.$i,'post_content'=>'Load fixture'));
 update_post_meta($id,'_b2b_start_ts',time()+($i===2?-1:1)*DAY_IN_SECONDS*($i+1));
 update_post_meta($id,'_b2b_end_ts',time()+($i===3?-1:1)*DAY_IN_SECONDS*($i+2));
 if($i===4) { update_post_meta($id,'b2b_cancelled_at',time()); }
 $f['events'][]=$id;
}
for($i=0;$i<1000;$i++) {
 // Direct bulk-data fixtures intentionally bypass password hashing and notifications.
 $wpdb->insert($wpdb->users,array('user_login'=>'ee-load-'.$tag.'-'.$i,'user_pass'=>'!','user_nicename'=>'ee-load-'.$tag.'-'.$i,'user_email'=>'ee-load-'.$tag.'-'.$i.'@example.com','user_registered'=>gmdate('Y-m-d H:i:s'),'display_name'=>'Load '.$i));
 $u=(int)$wpdb->insert_id; $f['users'][]=$u;
 $wpdb->insert($wpdb->posts,array('post_author'=>$u,'post_type'=>'company','post_status'=>'publish','post_title'=>'Load '.$tag.' '.$i,'post_content'=>'','post_excerpt'=>'','to_ping'=>'','pinged'=>'','post_content_filtered'=>'','post_date'=>current_time('mysql'),'post_date_gmt'=>current_time('mysql',true)));
 $c=(int)$wpdb->insert_id; $f['companies'][]=$c;
 $status=$i%%4===0?'deactivated':($i%%4===1?'awaiting_email_confirmation':'active');
 $wpdb->insert($wpdb->usermeta,array('user_id'=>$u,'meta_key'=>'company_id','meta_value'=>$c));
 $wpdb->insert($wpdb->usermeta,array('user_id'=>$u,'meta_key'=>'account_status','meta_value'=>$status==='deactivated'?'inactive':($status==='active'?'approved':$status)));
 $wpdb->insert($wpdb->postmeta,array('post_id'=>$c,'meta_key'=>'_b2b_account_status','meta_value'=>$status));
 $wpdb->insert($wpdb->postmeta,array('post_id'=>$c,'meta_key'=>'_b2b_registered_at','meta_value'=>gmdate('Y-m-d H:i:s')));
 $wpdb->insert($wpdb->postmeta,array('post_id'=>$c,'meta_key'=>'country','meta_value'=>'Bosnia and Herzegovina'));
 $status=$i%%4===0?'paused':($i%%4===1?'cancelled':'active');
 $wpdb->insert(b2b_company_registration_table(),array('event_id'=>$f['events'][$i%%5],'company_id'=>$c,'user_id'=>$u,'status'=>$status,'active_company_id'=>$status==='active'?$c:null,'registered_at'=>gmdate('Y-m-d H:i:s')));
}
for($batch=0;$batch<10;$batch++) {
 $values=array();
 for($j=0;$j<500;$j++) {
  $i=$batch*500+$j; $status=array('accepted','completed','pending','expired','cancelled','declined')[$i%%6];
  $future=$status!=='completed' && $status!=='expired'; $ts=time()+($future?1:-1)*DAY_IN_SECONDS*3;
  $values[]=$wpdb->prepare(' (%%d,%%d,%%d,%%d,%%s,%%s,%%s,%%s,%%s,%%s,%%s,%%s,%%s)', $f['events'][$i%%5],$f['companies'][$i%%1000],$f['companies'][($i+1)%%1000],$f['users'][$i%%1000],'online',gmdate('Y-m-d H:i:s',$ts),gmdate('Y-m-d H:i:s',$ts+1800),$status,'','','',gmdate('Y-m-d H:i:s'),gmdate('Y-m-d H:i:s'));
 }
 $wpdb->query('INSERT INTO '.b2b_meeting_table().' (event_id,sender_company_id,receiver_company_id,sender_user_id,type,start_at,end_at,status,message,link,cancellation_reason,created_at,updated_at) VALUES '.implode(',',$values));
 if($wpdb->last_error) { throw new RuntimeException($wpdb->last_error); }
}
b2b_clear_admin_overview(); echo wp_json_encode($f);
''' % (json.dumps(TOKEN), json.dumps(PASSWORD)))

try:
    client = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
    client.open(BASE + 'wp-login.php').read()
    client.open(BASE + 'wp-login.php', urllib.parse.urlencode({'log': 'ee-adminload-' + TOKEN, 'pwd': PASSWORD, 'testcookie': '1'}).encode()).read()
    counts = php('''
    global $wpdb; b2b_clear_admin_overview();
    $ids=b2b_admin_upcoming_event_ids(); $in=implode(',',array_map('intval',$ids))?:'0';
    $a=(int)$wpdb->get_var("SELECT COUNT(DISTINCT p.ID) FROM $wpdb->posts p JOIN $wpdb->postmeta m ON m.post_id=p.ID WHERE p.post_type='company' AND p.post_status NOT IN ('trash','auto-draft') AND m.meta_key='_b2b_account_status' AND m.meta_value='active'");
    $r=(int)$wpdb->get_var('SELECT COUNT(*) FROM '.b2b_company_registration_table()." WHERE status='active' AND event_id IN ($in)");
    $m=(int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM '.b2b_meeting_table()." WHERE status='accepted' AND end_at>%%s AND event_id IN ($in)",gmdate('Y-m-d H:i:s')));
    echo wp_json_encode(array($a,count($ids),$r,$m));
    '''.replace('%%s', '%s'))
    durations = []
    for run in range(3):
        start = time.perf_counter()
        html = client.open(BASE + 'wp-admin/admin.php?page=b2b-overview').read().decode()
        durations.append(time.perf_counter() - start)
        actual = [int(v.replace(',', '').replace(' ', '').replace('\xa0', '')) for v in re.findall(r'class="ee-admin-number">([^<]+)', html)]
        assert actual == counts, (actual, counts)
    assert max(durations) < 1, durations
    print('PASS: four figures match direct counts with 1,000 generated companies and 5,000 meetings')
    print('PASS: overview HTTP seconds (cold, warm, warm): ' + ', '.join('%.3f' % d for d in durations))
finally:
    php('''
    if ('local' !== wp_get_environment_type()) { throw new RuntimeException('Local only'); }
    global $wpdb; $f=json_decode(%s,true);
    $events=implode(',',array_map('intval',$f['events'])); $companies=implode(',',array_map('intval',$f['companies'])); $users=implode(',',array_map('intval',$f['users']));
    $wpdb->query('DELETE FROM '.b2b_meeting_table()." WHERE event_id IN ($events)");
    $wpdb->query('DELETE FROM '.b2b_company_registration_table()." WHERE event_id IN ($events)");
    $wpdb->query("DELETE FROM $wpdb->postmeta WHERE post_id IN ($companies)");
    $wpdb->query("DELETE FROM $wpdb->posts WHERE ID IN ($companies)");
    $wpdb->query("DELETE FROM $wpdb->usermeta WHERE user_id IN ($users)");
    $wpdb->query("DELETE FROM $wpdb->users WHERE ID IN ($users)");
    foreach($f['events'] as $id) { wp_delete_post($id,true); }
    require_once ABSPATH.'wp-admin/includes/user.php'; wp_delete_user($f['admin']); b2b_clear_admin_overview(); echo 'true';
    ''' % json.dumps(json.dumps(fixture)))
