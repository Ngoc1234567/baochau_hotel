<?php
defined('ABSPATH') || exit;

const BCH_HOTEL_ADDRESS = 'số nhà 31, đường Trần Can, tổ dân phố Trần Can, phường Điện Biên Phủ, tỉnh Điện Biên';

function bch_hotel_address() {
    $page=get_page_by_path('lien-he');
    $address=$page?trim((string)bch_field('bch_contact_address',BCH_HOTEL_ADDRESS,$page->ID)):'';
    if ($address==='') return BCH_HOTEL_ADDRESS;
    if (get_option('bch_address_version')!=='2026-12-02') return bch_refresh_address_text($address);
    return $address;
}

/** Replace the old street address inside contact copy, preserving other details. */
function bch_refresh_address_text($text) {
    return preg_replace('/(?:số nhà\s*)?\b31\b[^<\r\n]*?(?:tỉnh\s+Điện Biên|Điện Biên Phủ(?:,\s*(?:tỉnh\s+)?Điện Biên)?)/iu',BCH_HOTEL_ADDRESS,(string)$text);
}

/** Apply the requested address once; subsequent edits remain under admin control. */
add_action('admin_init',function () {
    if (!current_user_can('manage_options') || get_option('bch_address_version')==='2026-12-02') return;
    $contact=get_page_by_path('lien-he');
    if (!$contact) return;
    update_post_meta($contact->ID,'bch_contact_address',BCH_HOTEL_ADDRESS);
    update_post_meta($contact->ID,'_bch_contact_address','field_bch_contact_address');
    $ids=[(int)get_option('page_on_front'),(int)get_option('bch_policy_page'),(int)$contact->ID];
    foreach (['gioi-thieu','phong-nghi','tien-ich'] as $slug) {
        $page=get_page_by_path($slug);
        if ($page) $ids[]=(int)$page->ID;
    }
    foreach (array_unique(array_filter($ids)) as $id) {
        foreach (['bch_home_contact','bch_page_body'] as $field) {
            if (!metadata_exists('post',$id,$field)) continue;
            $old=get_post_meta($id,$field,true);
            $new=bch_refresh_address_text($old);
            if ($new!==$old) update_post_meta($id,$field,wp_slash($new));
        }
        $old=get_post_field('post_content',$id);
        $new=bch_refresh_address_text($old);
        if ($new!==$old) wp_update_post(wp_slash(['ID'=>$id,'post_content'=>$new]));
    }
    $old=get_theme_mod('bch_contact','');
    $new=bch_refresh_address_text($old);
    if ($new!==$old) set_theme_mod('bch_contact',$new);
    update_option('bch_address_version','2026-12-02');
},30);
