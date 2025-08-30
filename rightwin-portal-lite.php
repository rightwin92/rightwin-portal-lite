<?php
/**
 * Plugin Name: RightWin Portal Lite
 * Description: Simple QR portal with login/logout shortcodes, light theme, QR creation (Static/Dynamic with logo URL), and /qr/{alias} shortlinks. Powered by RIGHT WIN MEDIAS - 98427 16692
 * Version: 1.0.0
 * Author: Right Win Medias
 * License: GPLv2 or later
 */

if (!defined('ABSPATH')) exit;

/* -------------------------
   REGISTER QR POST TYPE + REWRITE
--------------------------*/
register_activation_hook(__FILE__, function(){
  register_post_type('rwqr_item',[
    'public'=>false,'show_ui'=>true,'label'=>'QR Items','supports'=>['title','author'],
    'menu_icon'=>'dashicons-qrcode'
  ]);
  add_rewrite_tag('%rwqr_alias%','([^&]+)');
  add_rewrite_rule('^qr/([^/]+)/?$','index.php?rwqr_alias=$matches[1]','top');
  flush_rewrite_rules();
});
add_action('init', function(){
  register_post_type('rwqr_item',['public'=>false,'show_ui'=>true,'label'=>'QR Items','supports'=>['title','author']]);
  add_rewrite_tag('%rwqr_alias%','([^&]+)');
});
add_action('template_redirect', function(){
  $alias=get_query_var('rwqr_alias');
  if(!$alias) return;
  $q=new WP_Query(['post_type'=>'rwqr_item','meta_key'=>'rwqr_alias','meta_value'=>sanitize_title_for_query($alias),'posts_per_page'=>1]);
  if(!$q->have_posts()){ status_header(404); wp_die('QR not found'); }
  $p=$q->posts[0];
  $target=get_post_meta($p->ID,'rwqr_target',true);
  if($target){ wp_redirect(esc_url_raw($target),302); exit; }
  wp_die('Target missing.');
});

/* -------------------------
   QR IMAGE URL (BROWSER FETCH — SAFE EVERYWHERE)
--------------------------*/
function rwqr_chart_url($text){
  return 'https://chart.googleapis.com/chart?cht=qr&chs=500x500&chld=M|2&chl='.rawurlencode($text);
}

/* -------------------------
   SHORTCODES
--------------------------*/
/* Login (native WordPress) */
add_shortcode('rightwin_native_login', function($atts){
  $a=shortcode_atts(['redirect'=>home_url('/'),'title'=>'Login'],$atts);
  ob_start();
  echo '<div class="rw-card">';
  if(is_user_logged_in()){
    $u=wp_get_current_user();
    echo '<h3>Hello, '.esc_html($u->display_name ?: $u->user_login).'</h3>';
    echo '<p><a class="rw-btn" href="'.esc_url(wp_logout_url($a['redirect'])).'">Logout</a></p>';
  } else {
    echo '<h3>'.esc_html($a['title']).'</h3>';
    wp_login_form(['redirect'=>$a['redirect'],'label_username'=>'Username or Email','label_log_in'=>'Login']);
    echo '<p style="margin-top:8px"><a href="'.esc_url(wp_lostpassword_url($a['redirect'])).'">Forgot password?</a> · <a href="'.esc_url(wp_registration_url()).'">Register</a></p>';
    echo '<p class="rw-powered">Powered by RIGHT WIN MEDIAS - 98427 16692</p>';
  }
  echo '</div>';
  return ob_get_clean();
});

/* Logout link (shows only when logged in) */
add_shortcode('rightwin_logout_link', function($atts){
  $a=shortcode_atts(['text'=>'Logout','redirect'=>home_url('/'),'class'=>'rw-btn'],$atts);
  if(!is_user_logged_in()) return '';
  return '<a class="'.esc_attr($a['class']).'" href="'.esc_url(wp_logout_url($a['redirect'])).'">'.esc_html($a['text']).'</a>';
});

/* Create QR form + list */
add_shortcode('rightwin_qr_form', function(){
  if(!is_user_logged_in()) return '<div class="rw-card">Please login first.</div>';
  $action=esc_url(admin_url('admin-post.php'));
  $nonce=wp_create_nonce('rwqr_create');
  ob_start(); ?>
  <div class="rw-card">
    <h3>Create QR</h3>
    <form method="post" action="<?php echo $action; ?>">
      <input type="hidden" name="action" value="rwqr_create">
      <input type="hidden" name="_rwqr_nonce" value="<?php echo esc_attr($nonce); ?>">
      <p><label>QR Name</label><br><input class="rw-input" name="title" required placeholder="Eg. Promo Link"></p>
      <p><label>Static or Dynamic</label><br>
        <select class="rw-input" name="mode">
          <option value="static">Static (non-trackable)</option>
          <option value="dynamic">Dynamic (short link /qr/alias)</option>
        </select></p>
      <p><label>Alias (dynamic only)</label><br><input class="rw-input" name="alias" placeholder="my-offer"></p>
      <p><label>Payload (URL or Text)</label><br><input class="rw-input" name="payload" required placeholder="https://example.com OR plain text"></p>
      <p><label>Center Logo URL (optional)</label><br><input class="rw-input" name="logo_url" placeholder="https://.../logo.png"></p>
      <p><button class="rw-btn" type="submit">Save & Generate</button></p>
    </form>
  </div>
  <?php
  // User’s QR list
  $q=new WP_Query(['post_type'=>'rwqr_item','author'=>get_current_user_id(),'posts_per_page'=>50,'post_status'=>['publish','draft','private']]);
  echo '<div class="rw-card"><h3>My QR Codes</h3>';
  if(!$q->have_posts()) echo '<p class="rw-muted">No QRs yet.</p>';
  while($q->have_posts()){ $q->the_post(); $id=get_the_ID();
    $alias=get_post_meta($id,'rwqr_alias',true);
    $short=$alias? home_url('/qr/'.$alias):'—';
    $payload=get_post_meta($id,'rwqr_payload',true);
    $qr_src=rwqr_chart_url($alias? $short:$payload); // image loads in browser (not server)
    echo '<div class="rw-row"><div><strong>'.esc_html(get_the_title()).'</strong><div class="rw-muted">Alias: '.esc_html($alias ?: '—').'</div><div class="rw-muted">Short: '.($alias? '<a target="_blank" href="'.esc_url($short).'">'.esc_html($short).'</a>':'—').'</div></div>';
    echo '<div><img src="'.esc_url($qr_src).'" alt="QR" style="height:90px;border-radius:8px"></div></div>';
  }
  wp_reset_postdata();
  echo '</div>';
  return ob_get_clean();
});

/* -------------------------
   PROCESS FORM (no AJAX)
--------------------------*/
add_action('admin_post_rwqr_create','rwqr_handle_create');
function rwqr_handle_create(){
  if(!is_user_logged_in()) wp_die('Login required');
  if(!isset($_POST['_rwqr_nonce']) || !wp_verify_nonce($_POST['_rwqr_nonce'],'rwqr_create')) wp_die('Bad request');

  $title=sanitize_text_field($_POST['title'] ?? '');
  $mode=sanitize_text_field($_POST['mode'] ?? 'static');
  $alias=sanitize_title($_POST['alias'] ?? '');
  $payload=trim($_POST['payload'] ?? '');
  $logo_url=esc_url_raw($_POST['logo_url'] ?? '');

  if(!$title || !$payload) wp_die('Please fill all required fields.');

  if($mode==='dynamic'){
    if(!$alias) $alias=sanitize_title('qr-'.wp_generate_password(6,false,false));
    // Ensure site-wide unique alias
    $exists=get_posts(['post_type'=>'rwqr_item','meta_key'=>'rwqr_alias','meta_value'=>$alias,'fields'=>'ids','posts_per_page'=>1]);
    if($exists) wp_die('Alias already in use. Choose another.');
  }

  $pid=wp_insert_post([
    'post_type'=>'rwqr_item','post_title'=>$title,'post_status'=>'publish','post_author'=>get_current_user_id()
  ]);
  if(is_wp_error($pid)) wp_die($pid->get_error_message());

  if($mode==='dynamic'){
    update_post_meta($pid,'rwqr_alias',$alias);
    update_post_meta($pid,'rwqr_target', esc_url_raw($payload)); // redirect target
  }
  update_post_meta($pid,'rwqr_payload',$payload);
  if($logo_url) update_post_meta($pid,'rwqr_logo_url',$logo_url);

  wp_safe_redirect( wp_get_referer() ?: home_url('/') );
  exit;
}

/* -------------------------
   LIGHT THEME (readable UI)
--------------------------*/
add_action('wp_head', function(){ ?>
  <style>
    body{background:#f6f7fb!important;color:#111!important;}
    .rw-card{background:#fff;border:1px solid #dfe3e8;padding:16px;margin:12px 0;border-radius:12px;}
    .rw-input{width:100%;padding:10px;border:1px solid #c9cdd3;border-radius:8px;background:#fff;color:#111;}
    .rw-btn{background:#004aad;color:#fff;border:0;border-radius:8px;padding:9px 14px;text-decoration:none;display:inline-flex;align-items:center;cursor:pointer;}
    .rw-row{display:flex;align-items:center;justify-content:space-between;border-top:1px solid #eee;padding:10px 0;gap:10px}
    .rw-muted{color:#333;font-size:12px}
    .rw-powered{color:#666;font-size:12px}
    label{font-weight:600;color:#111}
    @media (max-width:900px){ .rw-row{flex-direction:column;align-items:flex-start} }
  </style>
<?php });
