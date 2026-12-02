<?php
defined('ABSPATH') || exit;
add_action('admin_enqueue_scripts',function () {
    $page=sanitize_key($_GET['page']??'');
    if (($page==='bch-bookings' && current_user_can('bch_manage_bookings')) || ($page==='bch-rooms' && current_user_can('manage_options'))) {
        wp_enqueue_style('bch-admin-management',get_template_directory_uri().'/assets/admin-management.css',[],filemtime(get_template_directory().'/assets/admin-management.css'));
    }
    if (($_GET['page']??'')==='bch-settings' && current_user_can('manage_options')) {
        wp_enqueue_media();
        wp_enqueue_script('bch-settings',get_template_directory_uri().'/assets/admin-settings.js',['media-views'],'1.0.0',true);
    }
    if (($_GET['page']??'')!=='bch-rooms' || !current_user_can('manage_options')) return;
    wp_enqueue_script('bch-room-quantity',get_template_directory_uri().'/assets/admin-room-quantity.js',[],filemtime(get_template_directory().'/assets/admin-room-quantity.js'),true);
    wp_enqueue_media();
    wp_enqueue_script('bch-room-images',get_template_directory_uri().'/assets/admin-rooms.js',['media-views'],'1.0.0',true);
    wp_enqueue_style('bch-room-images',get_template_directory_uri().'/assets/admin-rooms.css',[],'1.0.0');
});
function bch_admin_room_images($value) {
    $images=[];
    foreach (preg_split('/\R/',trim($value)) as $line) {
        if (!trim($line)) continue;
        $url=esc_url_raw(trim($line),['http','https']);
        if (!$url || !wp_parse_url($url,PHP_URL_HOST)) throw new RuntimeException('URL ảnh không hợp lệ.');
        $images[]=$url;
    }
    $images=array_values(array_unique($images));
    if (count($images)>5) throw new RuntimeException('Mỗi hạng phòng được chọn tối đa 5 ảnh.');
    return $images;
}
add_action('admin_menu',function () {
    add_menu_page('Bảo Châu','Bảo Châu','bch_manage_bookings','bch-bookings','bch_admin_bookings','dashicons-building',26);
    add_submenu_page('bch-bookings','Đơn đặt phòng','Đơn đặt phòng','bch_manage_bookings','bch-bookings','bch_admin_bookings');
    add_submenu_page('bch-bookings','Tạo đơn tại quầy','Tạo đơn tại quầy','bch_manage_bookings','bch-counter','bch_admin_counter');
    add_submenu_page('bch-bookings','Hạng phòng','Hạng phòng','manage_options','bch-rooms','bch_admin_rooms');
    add_submenu_page('bch-bookings','Cấu hình','Cấu hình','manage_options','bch-settings','bch_admin_settings');
});
function bch_admin_input($name,$label,$value,$type='text') {
    echo '<p><label>'.esc_html($label).'<br><input class="regular-text" type="'.esc_attr($type).'" name="'.esc_attr($name).'" value="'.esc_attr($value).'" required></label></p>';
}
function bch_admin_error($e) { echo '<div class="notice notice-error"><p>'.esc_html($e->getMessage()).'</p></div>'; }
function bch_admin_settings() {
    if (!current_user_can('manage_options')) return;
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        check_admin_referer('bch_settings');
        try {
        $s=[];
        $s['qr_id']=absint($_POST['qr_id']??0);
        if ($s['qr_id'] && !wp_attachment_is_image($s['qr_id'])) throw new RuntimeException('Vui lòng chọn một ảnh QR hợp lệ.');
        $s['qr_url']=$s['qr_id']?(wp_get_attachment_image_url($s['qr_id'],'full')?:''):'';
        $s['payment_settings_in_admin']=1;
        foreach (['bank','holder','account','contact'] as $k) $s[$k]=sanitize_text_field(wp_unslash($_POST[$k]??''));
        $s['hours']=max(1,min(48,absint($_POST['hours']??2)));
        $s['deposit_policy']=sanitize_textarea_field(wp_unslash($_POST['deposit_policy']??BCH_POLICY));
        $s['policy']=sanitize_textarea_field(wp_unslash($_POST['policy']??BCH_POLICY));
        $s['free_upgrade']=isset($_POST['free_upgrade'])?1:0;
        $s['live']=isset($_POST['live'])?1:0; $s['mail']=isset($_POST['mail'])?1:0;
        $s['reception_mail']=isset($_POST['reception_mail'])?1:0;
        $reception_email=trim(wp_unslash($_POST['reception_email']??''));
        if (($reception_email!=='' && !is_email($reception_email)) || ($s['reception_mail'] && $reception_email==='')) throw new RuntimeException('Vui lòng nhập một địa chỉ email lễ tân hợp lệ.');
        $s['reception_email']=sanitize_email($reception_email);
        update_option('bch_settings',$s);
        echo '<div class="notice notice-success"><p>Đã lưu cấu hình.</p></div>';
        } catch (Throwable $e) { bch_admin_error($e); }
    }
    $s=bch_settings();
    echo '<div class="wrap"><h1>Cấu hình đặt phòng</h1><p>Chỉ bật nhận giữ chỗ sau khi thay toàn bộ dữ liệu mẫu và kiểm tra tài khoản nhận tiền.</p><form method="post">'; wp_nonce_field('bch_settings');
    foreach (['bank'=>'Ngân hàng','holder'=>'Chủ tài khoản','account'=>'Số tài khoản','contact'=>'Liên hệ lễ tân'] as $k=>$label) {
        echo '<p><label>'.esc_html($label).'<br><input class="regular-text" name="'.esc_attr($k).'" value="'.esc_attr($s[$k]).'"></label></p>';
    }
    echo '<div data-payment-qr><h2>Mã QR nhận tiền cọc</h2><input type="hidden" name="qr_id" value="'.esc_attr($s['qr_id']).'">';
    echo '<p><img data-qr-preview src="'.esc_url($s['qr_url']).'" alt="Mã QR nhận tiền cọc" style="max-width:240px;height:auto"'.(!$s['qr_url']?' hidden':'').'></p>';
    echo '<p><button type="button" class="button" data-qr-select>Chọn / tải ảnh QR</button> <button type="button" class="button" data-qr-remove'.(!$s['qr_url']?' hidden':'').'>Gỡ ảnh QR</button></p><p class="description" data-qr-status>Chọn mã QR đúng tài khoản ngân hàng ở trên, sau đó bấm Lưu thay đổi.</p></div>';
    bch_admin_input('hours','Thời gian giữ chỗ (1–48 giờ; mặc định: 2)',$s['hours'],'number');
    echo '<p><label for="bch-deposit-policy">Chính sách đặt cọc hiển thị khi đặt phòng</label><br><textarea id="bch-deposit-policy" name="deposit_policy" rows="7" cols="80" class="large-text" aria-describedby="bch-deposit-policy-help">'.esc_textarea($s['deposit_policy']).'</textarea></p><p id="bch-deposit-policy-help" class="description">Nội dung bên dưới phần Thông tin khách, phía trên ô đồng ý chính sách đặt cọc. Nội dung này cũng được dùng trên trang thông tin đơn, trang chính sách và email gửi khách.</p>';
    echo '<p><label>Chính sách bổ sung<br><textarea name="policy" rows="6" cols="80">'.esc_textarea($s['policy']).'</textarea></label></p>';
    foreach (['free_upgrade'=>'Cho phép nâng hạng miễn phí khi hết phòng: 1 giường đôi → 2 giường đôi (khách phải đồng ý)','live'=>'Mở nhận giữ chỗ thật (đã kiểm tra ngân hàng và tồn phòng)','mail'=>'Gửi email (đã cấu hình SMTP và thử nhận thư)'] as $k=>$label) echo '<p><label><input type="checkbox" name="'.esc_attr($k).'" value="1" '.checked($s[$k],1,false).'>'.esc_html($label).'</label></p>';
    echo '<h2>Email báo đơn mới cho lễ tân</h2><p><label>Email lễ tân<br><input class="regular-text" type="email" name="reception_email" value="'.esc_attr($s['reception_email']).'"></label></p>';
    echo '<p><label><input type="checkbox" name="reception_mail" value="1" '.checked($s['reception_mail'],1,false).'> Gửi email cho lễ tân khi có đơn mới từ website</label></p><p class="description">Gửi ngay sau khi lưu đơn thành công, kể cả khách không nhập email. Hoạt động độc lập với email gửi khách. Cần cấu hình SMTP và kiểm tra nhận thư trên hosting trước khi sử dụng.</p>';
    submit_button(); echo '</form></div>';
}
function bch_adjust_room_quantity($id,$delta) {
    if (!current_user_can('manage_options')) throw new RuntimeException('Bạn không có quyền sửa hạng phòng.');
    if ($id<1 || !in_array($delta,[-1,1],true)) throw new InvalidArgumentException('Thao tác tăng/giảm không hợp lệ.');
    return bch_atomic(function () use ($id,$delta) {
        global $wpdb;
        $room=bch_room($id);
        if (!$room) throw new RuntimeException('Hạng phòng không tồn tại, đã lưu trữ hoặc đang trong thùng rác.');
        $quantity=(int)$room->quantity+$delta;
        if ($quantity<0 || $quantity>10000) throw new RuntimeException('Số phòng phải từ 0 đến 10.000.');
        if ($delta<0) {
            $bookings=bch_overlap_rows('1000-01-01 00:00:00','9999-12-31 23:59:59',$id);
            if (bch_peak_occupancy($bookings)>$quantity) throw new RuntimeException('Số phòng mới thấp hơn số phòng đang được giữ/đã xác nhận.');
        }
        if ($wpdb->update(bch_table('rooms'),['quantity'=>$quantity],['id'=>$id])===false) throw new RuntimeException('Không lưu được số phòng.');
        $rooms=bch_rooms();
        if ($wpdb->last_error) throw new RuntimeException('Không đọc được tổng số phòng.');
        return ['id'=>$id,'quantity'=>$quantity,'total'=>array_sum(array_map(fn($r)=>(int)$r->quantity,$rooms))];
    });
}
add_action('wp_ajax_bch_room_quantity',function () {
    if (!current_user_can('manage_options')) wp_send_json_error(['message'=>'Bạn không có quyền sửa hạng phòng.'],403);
    if (!check_ajax_referer('bch_rooms','_wpnonce',false)) wp_send_json_error(['message'=>'Phiên đã hết hạn. Vui lòng tải lại trang.'],403);
    try {
        $result=bch_adjust_room_quantity(absint($_POST['id']??0),(int)($_POST['delta']??0));
        wp_send_json_success($result);
    } catch (Throwable $e) { wp_send_json_error(['message'=>$e->getMessage()],400); }
});
function bch_admin_rooms() {
    if (!current_user_can('manage_options')) return;
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        check_admin_referer('bch_rooms');
        try {
            if (($_POST['room_action']??'')==='quantity') {
                bch_adjust_room_quantity(absint($_POST['id']??0),(int)($_POST['delta']??0));
                echo '<div class="notice notice-success"><p>Đã cập nhật số phòng.</p></div>';
            } elseif (isset($_POST['room_action'])) {
                $action=sanitize_key($_POST['room_action']);
                if (!in_array($action,['trash','restore'],true)) throw new RuntimeException('Thao tác không hợp lệ.');
                bch_atomic(function () use ($action) {
                    $id=absint($_POST['id']??0);
                    if (!bch_room($id,true)) throw new RuntimeException('Không tìm thấy hạng phòng.');
                    $deleted=array_map('intval',get_option('bch_deleted_rooms',[]));
                    if ($action==='trash') $deleted[]=$id;
                    else $deleted=array_diff($deleted,[$id]);
                    update_option('bch_deleted_rooms',array_values(array_unique($deleted)));
                });
                echo '<div class="notice notice-success"><p>'.($action==='trash'?'Đã chuyển hạng phòng vào thùng rác. Đơn cũ được giữ nguyên.':'Đã khôi phục hạng phòng.').'</p></div>';
            } else {
            $data=[];
            foreach (['name','bed','amenities'] as $k) $data[$k]=sanitize_text_field(wp_unslash($_POST[$k]??''));
            $data['description']=sanitize_textarea_field(wp_unslash($_POST['description']??''));
            foreach (['quantity','capacity','area','price','hourly_price'] as $k) $data[$k]=absint($_POST[$k]??0);
            if (!$data['name'] || !$data['capacity'] || !$data['price'] || $data['quantity']>10000 || $data['price']>100000000 || $data['hourly_price']>100000000) throw new RuntimeException('Kiểm tra tên, sức chứa, số phòng và giá (tối đa 100 triệu/đêm).');
            $rates=[];
            foreach (preg_split('/\R/',trim(wp_unslash($_POST['rates']??''))) as $line) {
                if (!$line) continue;
                if (!preg_match('/^(\d{4}-\d{2}-\d{2})=(\d+)$/',trim($line),$m) || (int)$m[2]<1 || (int)$m[2]>100000000 || !bch_valid_date($m[1])) throw new RuntimeException('Giá riêng: mỗi dòng YYYY-MM-DD=950000, ngày phải hợp lệ.');
                $rates[$m[1]]=(int)$m[2];
            }
            $closed=array_values(array_filter(array_map('trim',preg_split('/\R/',wp_unslash($_POST['closed']??'')))));
            foreach ($closed as $day) if (!bch_valid_date($day)) throw new RuntimeException('Ngày đóng bán phải có dạng YYYY-MM-DD hợp lệ.');
            $images=bch_admin_room_images(wp_unslash($_POST['images']??''));
            $data['rates']=wp_json_encode($rates); $data['closed']=wp_json_encode($closed); $data['images']=wp_json_encode($images);
            bch_atomic(function () use ($data) {
                global $wpdb; $id=absint($_POST['id']??0); $table=bch_table('rooms');
                if ($id) {
                    if (!bch_room($id,true) || in_array($id,array_map('intval',get_option('bch_deleted_rooms',[])),true)) throw new RuntimeException('Hạng phòng không tồn tại hoặc đang trong thùng rác.');
                    // A reduction must not invalidate any existing occupied night.
                    $bookings=bch_overlap_rows('1000-01-01 00:00:00','9999-12-31 23:59:59',$id);
                    if (bch_peak_occupancy($bookings)>$data['quantity']) throw new RuntimeException('Số phòng mới thấp hơn số phòng đang được giữ/đã xác nhận.');
                    $ok=$wpdb->update($table,$data,['id'=>$id]);
                } else $ok=$wpdb->insert($table,$data);
                if ($ok===false) throw new RuntimeException('Không lưu được hạng phòng.');
            });
            echo '<div class="notice notice-success"><p>Đã lưu hạng phòng.</p></div>';
            }
        } catch (Throwable $e) { bch_admin_error($e); }
    }
    echo '<div class="wrap bch-admin bch-admin-rooms"><div class="bch-page-header"><div><h1>Hạng phòng</h1><p>Quản lý số lượng, giá bán và hình ảnh của từng hạng phòng.</p></div><a class="button button-primary" href="'.esc_url(admin_url('admin.php?page=bch-rooms')).'#bch-room-editor">+ Thêm hạng phòng</a></div>';
    $all_rooms=bch_rooms(true);
    $deleted=array_map('intval',get_option('bch_deleted_rooms',[]));
    $trash=($_GET['view']??'')==='trash';
    $rooms=array_values(array_filter($all_rooms,fn($room)=>in_array((int)$room->id,$deleted,true)===$trash));
    echo '<nav class="bch-filters" aria-label="Lọc hạng phòng"><a '.(!$trash?'aria-current="page" ':'').'href="'.esc_url(admin_url('admin.php?page=bch-rooms')).'">Danh sách hạng phòng</a><a '.($trash?'aria-current="page" ':'').'href="'.esc_url(admin_url('admin.php?page=bch-rooms&view=trash')).'">Thùng rác ('.count($deleted).')</a></nav>';
    $retired=array_map('intval',get_option('bch_retired_rooms',[]));
    $current=array_filter($all_rooms,fn($room)=>!in_array((int)$room->id,array_merge($retired,$deleted),true));
    echo '<p class="bch-admin-note"><strong>'.count($current).' hạng phòng · <span data-room-total>'.array_sum(array_map(fn($room)=>(int)$room->quantity,$current)).'</span> phòng tổng cộng</strong><br>Không tính hạng đã lưu trữ hoặc trong thùng rác.</p>';
    echo '<div class="bch-table-scroll" role="region" aria-label="Danh sách hạng phòng" tabindex="0"><table class="widefat bch-table"><caption class="screen-reader-text">Danh sách hạng phòng Bảo Châu</caption><thead><tr><th scope="col">Hạng phòng</th><th scope="col">Loại giường</th><th scope="col">Số phòng</th><th scope="col">Sức chứa / phòng</th><th scope="col">Giá / đêm</th><th scope="col">Trạng thái</th><th scope="col">Thao tác</th></tr></thead><tbody>';
    foreach ($rooms as $room) {
        $url=add_query_arg(['page'=>'bch-rooms','edit'=>$room->id],admin_url('admin.php')).'#bch-room-editor';
        $archived=in_array((int)$room->id,$retired,true);
        $status=$trash?'Trong thùng rác':($archived?'Đã lưu trữ':((int)$room->quantity>0?'Đang kinh doanh':'Tạm ngừng bán'));
        $status_class=$trash?'cancelled':($archived?'expired':((int)$room->quantity>0?'confirmed':'pending'));
        $quantity_control=esc_html($room->quantity);
        if (!$trash && !$archived) {
            $quantity_control='<form method="post" class="bch-room-quantity" action="'.esc_url(admin_url('admin.php?page=bch-rooms')).'" data-ajax-url="'.esc_url(admin_url('admin-ajax.php')).'">'.wp_nonce_field('bch_rooms','_wpnonce',true,false).'<input type="hidden" name="room_action" value="quantity"><input type="hidden" name="id" value="'.esc_attr($room->id).'">';
            $quantity_control.='<div class="bch-quantity-controls"><button class="button" type="submit" name="delta" value="-1" aria-label="'.esc_attr('Giảm số phòng '.$room->name).'"'.((int)$room->quantity<=0?' disabled':'').'>−</button><output data-quantity-value>'.esc_html($room->quantity).'</output><button class="button" type="submit" name="delta" value="1" aria-label="'.esc_attr('Tăng số phòng '.$room->name).'"'.((int)$room->quantity>=10000?' disabled':'').'>+</button></div><span class="bch-quantity-message" role="status" aria-live="polite"></span></form>';
        }
        echo '<tr><th scope="row"><a href="'.esc_url($url).'">'.esc_html($room->name).'</a></th><td>'.esc_html($room->bed).'</td><td>'.$quantity_control.'</td><td>'.esc_html($room->capacity).' khách</td><td style="white-space:nowrap">'.esc_html(bch_money($room->price)).'</td><td>'.'<span class="bch-status bch-status-'.esc_attr($status_class).'">'.esc_html($status).'</span></td><td><a class="button button-small" href="'.esc_url($url).'" aria-label="'.esc_attr('Sửa '.$room->name).'">Sửa</a>';
        echo '<form method="post" action="'.esc_url(admin_url('admin.php?page=bch-rooms'.($trash?'&view=trash':''))).'" style="display:inline-block;margin-left:6px">';
        wp_nonce_field('bch_rooms');
        echo '<input type="hidden" name="id" value="'.esc_attr($room->id).'"><button class="button button-small" type="submit" name="room_action" value="'.($trash?'restore':'trash').'" aria-label="'.esc_attr(($trash?'Khôi phục ':'Xóa ').$room->name).'">'.($trash?'Khôi phục':'Xóa').'</button></form></td></tr>';
    }
    if (!$rooms) echo '<tr><td colspan="7">Chưa có hạng phòng. Thêm hạng phòng bằng biểu mẫu bên dưới.</td></tr>';
    echo '</tbody></table></div>';
    if ($trash) { echo '</div>'; return; }
    $r=bch_room(absint($_GET['edit']??0),true);
    if ($r && in_array((int)$r->id,$deleted,true)) { echo '<p>Hạng phòng ở trong thùng rác. Hãy khôi phục trước khi sửa.</p></div>'; return; }
    if ($r && in_array((int)$r->id,array_map('intval',get_option('bch_retired_rooms',[])),true)) echo '<p class="notice notice-info">Hạng phòng mẫu đã lưu trữ, không hiển thị và không nhận đơn mới. Dữ liệu được giữ để đối chiếu đơn cũ.</p>';
    echo '<section class="bch-editor" aria-labelledby="bch-room-editor"><h2 id="bch-room-editor">'.($r?'Sửa hạng phòng: '.esc_html($r->name):'Thêm hạng phòng').'</h2><form method="post">'; wp_nonce_field('bch_rooms');
    echo '<fieldset class="bch-field-grid"><legend>Thông tin & giá phòng</legend>';
    echo '<input type="hidden" name="id" value="'.esc_attr($r->id??0).'">';
    foreach (['name'=>'Tên hạng','quantity'=>'Số phòng thực tế (0 để ngừng bán)','capacity'=>'Sức chứa','area'=>'Diện tích m²','bed'=>'Loại giường','price'=>'Giá mặc định / đêm (VND)','hourly_price'=>'Giá nghỉ giờ / 2 giờ đầu (VND, 0 để ngừng bán giờ)','amenities'=>'Tiện nghi (cách nhau bằng dấu phẩy)'] as $k=>$label) bch_admin_input($k,$label,$r->$k??'',in_array($k,['quantity','capacity','area','price','hourly_price'])?'number':'text');
    echo '</fieldset><fieldset class="bch-field-grid bch-field-grid-wide"><legend>Mô tả & lịch bán phòng</legend>';
    $rates=[]; foreach (json_decode($r->rates??'{}',true)?:[] as $date=>$price) $rates[]="$date=$price";
    foreach (['description'=>['Mô tả',$r->description??''],'rates'=>['Giá từng đêm: YYYY-MM-DD=950000',implode("\n",$rates)],'closed'=>['Ngày đóng bán: YYYY-MM-DD, mỗi dòng một ngày',implode("\n",json_decode($r->closed??'[]',true)?:[])],'images'=>['URL ảnh được phép sử dụng, mỗi dòng một URL',implode("\n",json_decode($r->images??'[]',true)?:[])]] as $k=>$field) echo '<p><label>'.esc_html($field[0]).'<br><textarea rows="5" cols="80" name="'.esc_attr($k).'">'.esc_textarea($field[1]).'</textarea></label></p>';
    echo '</fieldset>';
    submit_button('Lưu hạng phòng'); echo '</form></section></div>';
}
function bch_valid_date($s) { $d=DateTimeImmutable::createFromFormat('!Y-m-d',$s); return $d && $d->format('Y-m-d')===$s; }
function bch_admin_bookings() {
    if (!current_user_can('bch_manage_bookings')) return;
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        check_admin_referer('bch_booking_action');
        try {
            $action=sanitize_key($_POST['action']??'');
            if ($action==='confirm' && empty($_POST['verified'])) throw new RuntimeException('Cần xác nhận đã đối chiếu và nhận đủ cọc.');
            if ($action==='delete' && empty($_POST['delete_verified'])) throw new RuntimeException('Vui lòng xác nhận xóa vĩnh viễn đơn. Thao tác này không thể khôi phục.');
            $trash_action=in_array($action,['trash','restore','delete'],true);
            $r=$trash_action?bch_booking_trash(absint($_POST['id']??0),$action):bch_transition(absint($_POST['id']??0),$action,!empty($_POST['balance_verified']));
            if (!$r) throw new RuntimeException('Trạng thái không cho phép thao tác. Đơn hết hạn không được khôi phục; hãy kiểm tra tồn trước khi tạo đơn mới.');
            if (!$trash_action) bch_mail($r);
            echo '<div class="notice notice-success"><p>'.($action==='delete'?'Đã xóa vĩnh viễn đơn.':'Đã cập nhật đơn.').'</p></div>';
        } catch (Throwable $e) { bch_admin_error($e); }
    }
    bch_expire(); global $wpdb;
    $page=max(1,absint($_GET['paged']??1)); $filter=sanitize_key($_GET['status']??'');
    $trash=($_GET['view']??'')==='trash';
    $where=' WHERE deleted_at IS '.($trash?'NOT NULL':'NULL');
    if (in_array($filter,['pending','confirmed','checked_in','expired','cancelled'],true)) $where.=$wpdb->prepare(' AND status=%s',$filter);
    $rows=$wpdb->get_results($wpdb->prepare('SELECT * FROM '.bch_table('bookings').$where.' ORDER BY id DESC LIMIT 30 OFFSET %d',($page-1)*30));
    echo '<div class="wrap bch-admin bch-admin-bookings"><div class="bch-page-header"><div><h1>Đơn đặt phòng</h1><p>Theo dõi khách lưu trú, tiền cọc và tình trạng từng đơn.</p></div><a class="button button-primary" href="'.esc_url(admin_url('admin.php?page=bch-counter')).'">+ Tạo đơn tại quầy</a></div><div class="bch-admin-note"><strong>Kiểm tra chuyển khoản thực tế trước khi xác nhận cọc.</strong><br>Thời gian hiển thị theo giờ Việt Nam. Trạng thái email chỉ ghi nhận kết quả gửi, không bảo đảm thư đã đến hộp thư.</div>';
    $valid_filters=['pending','confirmed','checked_in','expired','cancelled'];
    echo '<nav class="bch-filters" aria-label="Lọc đơn đặt phòng"><a '.(!$trash && !in_array($filter,$valid_filters,true)?'aria-current="page" ':'').'href="?page=bch-bookings">Tất cả</a>';
    foreach ($valid_filters as $s) echo '<a '.(!$trash && $filter===$s?'aria-current="page" ':'').'href="?page=bch-bookings&status='.esc_attr($s).'">'.esc_html(bch_status($s)).'</a>';
    echo '<a '.($trash?'aria-current="page" ':'').'href="?page=bch-bookings&view=trash">Thùng rác</a></nav>';
    echo '<div class="bch-table-scroll" role="region" aria-label="Danh sách đơn đặt phòng" tabindex="0"><table class="widefat bch-table bch-bookings-table"><caption class="screen-reader-text">Danh sách đơn đặt phòng Bảo Châu</caption><thead><tr><th scope="col">Đơn / khách</th><th scope="col">Lưu trú</th><th scope="col">Tiền / trạng thái</th><th scope="col">Thao tác</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        echo '<tr><td><strong class="bch-booking-code">'.esc_html($r->code).'</strong><span class="bch-meta">'.esc_html(($r->source??'website')==='counter'?'Tại quầy · User #'.$r->created_by:'Website').' · '.esc_html(wp_date('H:i - d/m/Y',strtotime($r->created_at.' UTC'),new DateTimeZone('Asia/Ho_Chi_Minh'))).'</span><div class="bch-guest"><strong>'.esc_html($r->name).'</strong><br>'.esc_html($r->phone).'<br>'.esc_html($r->email).'</div>'.(!empty($r->notes)?'<div class="bch-booking-notes"><strong>Ghi chú yêu cầu riêng</strong><br>'.nl2br(esc_html($r->notes)).'</div>':'').'</td><td><strong>'.esc_html($r->room_name).'</strong><br>'.esc_html(bch_upgrade_description($r)).'<p class="bch-stay">'.esc_html(bch_stay_label($r)).'</p>'.esc_html($r->guests).' khách</td><td><span class="bch-status bch-status-'.esc_attr(sanitize_key($r->status)).'">'.esc_html(bch_status($r->status)).'</span><dl class="bch-payment"><div><dt>Tổng tiền</dt><dd>'.esc_html(bch_money($r->total)).'</dd></div><div><dt>Tiền cọc</dt><dd>'.esc_html(bch_money($r->deposit)).'</dd></div><div><dt>Còn lại sau cọc</dt><dd>'.esc_html(bch_money(bch_balance_due($r))).'</dd></div></dl><div class="bch-booking-meta">Hạn giữ chỗ: '.esc_html(wp_date('H:i - d/m/Y',strtotime($r->expires_at.' UTC'),new DateTimeZone('Asia/Ho_Chi_Minh'))).'<br>Email khách: '.($r->mail_sent?'đã gửi':'chưa gửi / lỗi');
        echo '<br>Email lễ tân: '.([0=>'chưa gửi',1=>'đã gửi',2=>'gửi lỗi'][(int)($r->reception_mail_status??0)]??'chưa gửi');
        if ($r->confirmed_at) echo '<br>Xác nhận: '.esc_html(wp_date('H:i - d/m/Y',strtotime($r->confirmed_at.' UTC'),new DateTimeZone('Asia/Ho_Chi_Minh'))).' · User #'.esc_html($r->confirmed_by);
        if ($r->status==='checked_in') echo '<br><strong>Đã thu đủ tiền phòng</strong><br>Thu khi nhận phòng: '.esc_html(bch_money($r->balance_paid)).'<br>Nhận phòng: '.esc_html(wp_date('H:i - d/m/Y',strtotime($r->checked_in_at.' UTC'),new DateTimeZone('Asia/Ho_Chi_Minh'))).' · User #'.esc_html($r->checked_in_by);
        echo '</div></td><td class="bch-booking-actions">';
        if (!$trash && in_array($r->status,['pending','confirmed'],true)) {
            echo '<form method="post">'; wp_nonce_field('bch_booking_action'); echo '<input type="hidden" name="id" value="'.esc_attr($r->id).'">';
            if ($r->status==='pending') echo '<p><label><input type="checkbox" name="verified" value="1"> Đã đối chiếu đủ '.esc_html(bch_money($r->deposit)).'</label></p><button class="button button-primary" name="action" value="confirm">Xác nhận cọc</button> ';
            if ($r->status==='confirmed') echo '<p><label><input type="checkbox" name="balance_verified" value="1"> Đã thu đủ tiền còn lại: <strong>'.esc_html(bch_money(bch_balance_due($r))).'</strong></label></p><button class="button button-primary" name="action" value="checkin">Xác nhận đã nhận phòng</button> ';
            echo '<button class="button" name="action" value="cancel">Hủy đơn</button></form>';
        }
        if ($trash || in_array($r->status,['cancelled','expired'],true)) {
            echo '<form method="post">'; wp_nonce_field('bch_booking_action');
            echo '<input type="hidden" name="id" value="'.esc_attr($r->id).'"><button class="button" name="action" value="'.($trash?'restore':'trash').'">'.($trash?'Khôi phục':'Xóa').'</button></form>';
            if ($trash && in_array($r->status,['cancelled','expired'],true)) {
                echo '<form method="post">'; wp_nonce_field('bch_booking_action');
                echo '<input type="hidden" name="id" value="'.esc_attr($r->id).'"><input type="hidden" name="action" value="delete"><p><label><input type="checkbox" name="delete_verified" value="1" required> Tôi xác nhận xóa vĩnh viễn đơn '.esc_html($r->code).', không thể khôi phục.</label></p><button class="button button-link-delete">Xóa vĩnh viễn</button></form>';
            }
        } elseif (!$trash) echo '<p class="description">Chỉ xóa đơn đã hủy hoặc hết hạn.</p>';
        echo '</td></tr>';
    }
    if (!$rows) echo '<tr><td colspan="4" class="bch-empty">Chưa có đơn đặt phòng trong mục này.</td></tr>';
    echo '</tbody></table></div><p class="bch-pagination">';
    if ($page>1) echo '<a href="'.esc_url(add_query_arg('paged',$page-1)).'">← Trang trước</a> ';
    if (count($rows)===30) echo '<a href="'.esc_url(add_query_arg('paged',$page+1)).'">Trang sau →</a>';
    echo '</p></div>';
}
