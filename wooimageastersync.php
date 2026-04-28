<?php
/**
 * Plugin Name: Woo Image Master Sync
 * Description: Upload from PC, Sync to Products via SKU, Bulk Prefix/Suffix tools.
 * Version: 2.2
 * Author: Domonique Dantu
 * Text Domain: wooimagemastersync
 */
if (!defined('ABSPATH')) exit;

class WooImageMasterSync {

    public function __construct() {
        add_action('admin_menu', [$this, 'add_menu']);
        add_action('wp_ajax_wim_bridge_upload', [$this, 'ajax_bridge_upload']);
        add_action('wp_ajax_wim_start_mapping', [$this, 'ajax_start_mapping']);
        add_action('wp_ajax_wim_browse_server', [$this, 'ajax_browse_server']);
        add_action('wp_ajax_wim_create_folder', [$this, 'ajax_create_folder']);
        add_action('wp_ajax_wim_get_mapping_preview', [$this, 'ajax_get_mapping_preview']);
    }

    public function add_menu() {
        add_submenu_page('edit.php?post_type=product', 'Image Sync Master', 'Image Sync Master', 'manage_options', 'woo-image-bridge', [$this, 'render_ui']);
    }

    /**
     * Helper to safely process a local file into the Media Library
     * This avoids issues with is_uploaded_file() checks in standard WP sideloading.
     */
    private function wim_handle_local_sideload($file_path, $parent_post_id) {
        if (!file_exists($file_path)) return new WP_Error('missing', 'File not found on server.');

        $upload_dir = wp_upload_dir();
        $filename   = basename($file_path);
        
        // Ensure path is writable
        $dest_path = trailingslashit($upload_dir['path']) . $filename;

        // If file exists in media library, create a unique name
        if (file_exists($dest_path)) {
            $filename = time() . '_' . $filename;
            $dest_path = trailingslashit($upload_dir['path']) . $filename;
        }

        // Copy from staging area to WordPress Uploads
        if (!copy($file_path, $dest_path)) { 
            return new WP_Error('copy_failed', 'Could not copy file to uploads folder.');
        }

        $wp_filetype = wp_check_filetype($filename, null);
        $attachment = [
            'post_mime_type' => $wp_filetype['type'],
            'post_title'     => sanitize_file_name(pathinfo($filename, PATHINFO_FILENAME)),
            'post_content'   => '',
            'post_status'    => 'inherit'
        ];

        $attach_id = wp_insert_attachment($attachment, $dest_path, $parent_post_id);

        if (is_wp_error($attach_id)) return $attach_id;

        // Generate the thumbnails for WooCommerce display
        require_once(ABSPATH . 'wp-admin/includes/image.php');
        $attach_data = wp_generate_attachment_metadata($attach_id, $dest_path);
        wp_update_attachment_metadata($attach_id, $attach_data);

        return $attach_id;
    }

    public function render_ui() {
        $upload_dir = wp_upload_dir();
        $default_path = trailingslashit($upload_dir['basedir']) . 'sync_staging';
        ?>
        <div class="wrap">
            <h1 style="font-weight:900;">Woo Image Sync <span style="font-size:10px; background:#6b46c1; color:#fff; padding:3px 10px; border-radius:12px; vertical-align:middle; margin-left:10px;">MASTER v7.1</span></h1>

            <div style="display:grid; grid-template-columns: 1fr 380px; gap:20px; margin-top:20px;">
                
                <div style="background:#fff; border:1px solid #ccd0d4; padding:25px; border-radius:8px; box-shadow: 0 4px 15px rgba(0,0,0,0.05);">
                    <h2 style="margin-top:0; color:#2271b1;">1. Destination & Selection</h2>
                    <div style="background:#f0f0f1; padding:15px; border-radius:5px; margin:15px 0; border: 1px solid #dcdcde; display:flex; gap:10px; align-items:center;">
                        <input type="text" id="wim_path" class="large-text" value="<?php echo esc_attr($default_path); ?>" style="font-family:monospace; flex:1;">
                        <button id="wim-browse-btn" class="button button-secondary">Browse Server</button>
                        <button id="wim-new-folder-main" class="button">New Folder</button>
                    </div>

                    <div id="drop-zone" style="border: 2px dashed #3498db; padding: 30px; text-align: center; border-radius: 10px; background: #f7f9fc; margin-bottom:15px;">
                        <input type="file" id="local-files" multiple accept="image/*">
                        <p id="file-count-display" style="font-weight:bold; color:#2271b1; margin-top:10px;"></p>
                    </div>
                    
                    <button id="wim-upload-btn" class="button button-primary button-large" style="width:100%; height:40px;" disabled>UPLOAD TO SERVER</button>

                    <hr style="margin:25px 0;">

                    <h2 style="margin-top:0; color:#27ae60;">2. Mapping & Sync</h2>
                    
                    <div style="background:#f0f6fb; padding:15px; border:1px solid #c3d7e5; border-radius:5px; margin-bottom:15px;">
                        <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                            <strong>Bulk Edit SKUs:</strong>
                            <input type="text" id="wim_custom_text" placeholder="e.g. -Each" style="width:120px;">
                            <button id="wim-add-prefix" class="button button-secondary">Add to Start</button>
                            <button id="wim-add-suffix" class="button button-secondary">Add to End</button>
                            <button id="wim-reset-skus" class="button" title="Reset to original filename">Reset</button>
                        </div>
                    </div>

                    <div id="mapping-preview-area" style="display:none; margin-bottom:15px;">
                        <div style="max-height: 300px; overflow-y: auto; border: 1px solid #ccd0d4; border-radius:4px;">
                            <table class="wp-list-table widefat fixed striped">
                                <thead><tr><th>File Name</th><th>Target SKU</th></tr></thead>
                                <tbody id="mapping-table-body"></tbody>
                            </table>
                        </div>
                    </div>

                    <div style="display:flex; flex-wrap:wrap; gap:10px; background:#f9f9f9; padding:15px; border-radius:5px; border:1px solid #eee;">
                        <label><input type="checkbox" id="wim_dry_run" checked> Dry Run</label>
                        <label><input type="checkbox" id="wim_gallery" checked> Gallery</label>
                        <button id="wim-refresh-mapping" class="button">Refresh Table</button>
                        <button id="wim-map-btn" class="button button-primary" style="flex:1; font-weight:bold;">SYNC TO PRODUCTS</button>
                    </div>
                </div>

                <div style="background:#2c3338; color:#fff; padding:25px; border-radius:8px; height:fit-content;">
                    <h2 style="color:#fff; margin-top:0;">Monitor</h2>
                    <div style="background:#444; height:12px; border-radius:10px; margin-bottom:10px; overflow:hidden;">
                        <div id="wim-bar" style="background:#3498db; width:0%; height:100%; transition:0.3s;"></div>
                    </div>
                    <p>Status: <strong id="wim-status-text" style="color:#3498db;">Standing By</strong></p>
                    <button id="wim-clear-log" class="button" style="width:100%; background:#666; color:#fff; border:none; margin-top:20px;">Clear Log</button>
                </div>
            </div>

            <div id="wim-log" style="background:#1e1e1e; color:#2ecc71; padding:20px; margin-top:20px; height:200px; overflow-y:auto; font-family:monospace; border-radius:5px; font-size:12px; white-space: pre-wrap; line-height:1.5;">> Ready.</div>
        </div>

        <div id="wim-browser-modal" style="display:none; position:fixed; top:10%; left:25%; width:50%; background:#fff; border:1px solid #999; z-index:9999; box-shadow:0 0 50px rgba(0,0,0,0.5); border-radius:8px;">
            <div style="padding:15px; background:#2271b1; color:#fff; font-weight:bold; display:flex; justify-content:space-between; align-items:center;">
                Server Directory Browser <span id="close-browser" style="cursor:pointer; font-size:24px;">&times;</span>
            </div>
            <div id="wim-browser-content" style="height:350px; overflow-y:auto; padding:15px; background:#f9f9f9; font-family:monospace;"></div>
        </div>

        <script>
        jQuery(document).ready(function($) {
            let filesToUpload = [];

            function updateLog(msg) {
                const $log = $('#wim-log');
                $log.append('\n[' + new Date().toLocaleTimeString() + '] ' + msg);
                $log.scrollTop($log[0].scrollHeight);
            }

            $('#wim-browse-btn').click(function(e) {
                e.preventDefault();
                $('#wim-browser-modal').show();
                fetchDir($('#wim_path').val());
            });

            $('#close-browser').click(() => $('#wim-browser-modal').hide());

            function fetchDir(path) {
                $.post(ajaxurl, {action: 'wim_browse_server', path: path}, function(res) {
                    let html = '<div class="dir-item" data-path="'+res.data.parent+'" style="cursor:pointer; color:#2271b1; font-weight:bold; padding:8px; border-bottom:1px solid #ddd;">🔙 [Go Up]</div>';
                    res.data.dirs.forEach(d => {
                        html += '<div class="dir-item" data-path="'+d.path+'" style="cursor:pointer; padding:8px; border-bottom:1px solid #eee;">📁 '+d.name+'</div>';
                    });
                    $('#wim-browser-content').html(html);
                });
            }

            $(document).on('click', '.dir-item', function() {
                let p = $(this).data('path');
                $('#wim_path').val(p);
                fetchDir(p);
            });

            $('#wim-add-prefix').click(function() {
                let txt = $('#wim_custom_text').val().trim();
                $('.sku-map-input').each(function() { $(this).val(txt + $(this).val()); });
            });

            $('#wim-add-suffix').click(function() {
                let txt = $('#wim_custom_text').val().trim();
                $('.sku-map-input').each(function() { $(this).val($(this).val() + txt); });
            });

            $('#wim-reset-skus').click(function() {
                $('.sku-map-input').each(function() {
                    let filename = $(this).data('file').split('.')[0];
                    $(this).val(filename.split('_')[0]);
                });
            });

            $('#local-files').on('change', function(e) {
                filesToUpload = Array.from(e.target.files);
                $('#file-count-display').text(filesToUpload.length + ' files selected.');
                $('#wim-upload-btn').prop('disabled', false);
            });

            $('#wim-upload-btn').click(function() {
                $(this).prop('disabled', true);
                uploadBatch(0);
            });

            function uploadBatch(index) {
                if (index >= filesToUpload.length) {
                    updateLog("Upload Finished.");
                    $('#wim-refresh-mapping').click();
                    return;
                }
                let formData = new FormData();
                formData.append('action', 'wim_bridge_upload');
                formData.append('server_path', $('#wim_path').val());
                for (let i = 0; i < 5 && (index + i) < filesToUpload.length; i++) formData.append('files[]', filesToUpload[index + i]);

                $.ajax({ url: ajaxurl, type: 'POST', data: formData, contentType: false, processData: false, success: function(res) {
                    if (res.data.log) updateLog(res.data.log);
                    uploadBatch(index + 5);
                }});
            }

            $('#wim-refresh-mapping').click(function() {
                $.post(ajaxurl, {action: 'wim_get_mapping_preview', path: $('#wim_path').val()}, function(res) {
                    if(res.success && res.data.count > 0) {
                        $('#mapping-table-body').html(res.data.html);
                        $('#mapping-preview-area').fadeIn();
                        updateLog("Table refreshed.");
                    }
                });
            });

            $('#wim-map-btn').click(function() {
                let mapping = {};
                $('.sku-map-input').each(function() { mapping[$(this).data('file')] = $(this).val(); });
                $('#wim-status-text').text('Syncing...');
                syncBatch(0, mapping);
            });

            function syncBatch(offset, mapping) {
                $.post(ajaxurl, {
                    action: 'wim_start_mapping',
                    path: $('#wim_path').val(),
                    dry_run: $('#wim_dry_run').is(':checked'),
                    gallery: $('#wim_gallery').is(':checked'),
                    mapping: mapping,
                    offset: offset
                }, function(res) {
                    if (res.success) {
                        if (res.data.log) updateLog(res.data.log);
                        $('#wim-bar').css('width', Math.round(((offset + res.data.count) / res.data.total) * 100) + '%');
                        if (res.data.has_more) syncBatch(offset + res.data.count, mapping);
                        else { updateLog("Sync Finished."); $('#wim-status-text').text('Finished'); }
                    }
                });
            }

            $('#wim-new-folder-main').click(function() {
                let n = prompt("Folder Name:");
                if(n) $.post(ajaxurl, {action: 'wim_create_folder', path: $('#wim_path').val(), name: n}, () => updateLog("Folder created."));
            });

            $('#wim-clear-log').click(() => $('#wim-log').html('> Log cleared.'));
        });
        </script>
        <?php
    }

    public function ajax_browse_server() {
        $path = trailingslashit($_POST['path']);
        $dirs = [];
        if(is_dir($path)) {
            foreach(scandir($path) as $item) {
                if($item != '.' && $item != '..' && is_dir($path . $item)) $dirs[] = ['name' => $item, 'path' => $path . $item];
            }
        }
        wp_send_json_success(['dirs' => $dirs, 'parent' => dirname($path)]);
    }

    public function ajax_bridge_upload() {
        $path = trailingslashit($_POST['server_path']);
        if (!file_exists($path)) wp_mkdir_p($path);
        $log = "";
        if (!empty($_FILES['files'])) {
            foreach ($_FILES['files']['name'] as $k => $name) {
                $safe = sanitize_file_name($name);
                move_uploaded_file($_FILES['files']['tmp_name'][$k], $path . $safe);
                $log .= "Uploaded: $safe. ";
            }
        }
        wp_send_json_success(['log' => $log]);
    }

    public function ajax_get_mapping_preview() {
        $path = trailingslashit($_POST['path']);
        $files = glob($path . "*.{jpg,jpeg,png,webp,JPG,JPEG,PNG}", GLOB_BRACE);
        if (empty($files)) wp_send_json_success(['html' => '', 'count' => 0]);
        $html = "";
        foreach($files as $f) {
            $fn = basename($f);
            $sku = explode('_', pathinfo($fn, PATHINFO_FILENAME))[0];
            $html .= "<tr><td>$fn</td><td><input type='text' class='sku-map-input' data-file='".esc_attr($fn)."' value='".esc_attr($sku)."' style='width:100%;'></td></tr>";
        }
        wp_send_json_success(['html' => $html, 'count' => count($files)]);
    }

    public function ajax_start_mapping() {
        $path = trailingslashit($_POST['path']);
        $offset = intval($_POST['offset']);
        $mapping = isset($_POST['mapping']) ? $_POST['mapping'] : [];
        $files = glob($path . "*.{jpg,jpeg,png,webp,JPG,JPEG,PNG}", GLOB_BRACE);
        $batch = array_slice($files, $offset, 5);
        $log = "";
        global $wpdb;

        foreach($batch as $file) {
            $fn = basename($file);
            $sku = isset($mapping[$fn]) ? trim(sanitize_text_field($mapping[$fn])) : explode('_', pathinfo($fn, PATHINFO_FILENAME))[0];
            
            // Find Product by SKU
            $pid = $wpdb->get_var($wpdb->prepare("SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_sku' AND TRIM(meta_value) = %s LIMIT 1", $sku));

            if(!$pid) { 
                $log .= "SKU '$sku' Not Found. "; 
                continue; 
            }

            if($_POST['dry_run'] === 'false') {
                // Upload/Register image
                $id = $this->wim_handle_local_sideload($file, $pid);
                
                if(!is_wp_error($id)) {
                    $product = wc_get_product($pid);
                    if($product) {
                        // Logic for Gallery (if filename contains underscore)
                        if(strpos($fn, '_') !== false && $_POST['gallery'] === 'true') {
                            $gallery = $product->get_gallery_image_ids();
                            $gallery[] = $id;
                            $product->set_gallery_image_ids(array_filter($gallery));
                            $log .= "Linked Gallery $sku. ";
                        } else {
                            $product->set_image_id($id);
                            $log .= "Linked Feature $sku. ";
                        }
                        // Save triggers the WooCommerce cache purge
                        $product->save();
                    }
                } else {
                    $log .= "Sideload Error: " . $id->get_error_message() . " ";
                }
            } else { 
                $log .= "[Dry] SKU '$sku' Found. "; 
            }
        }
        wp_send_json_success(['log' => $log, 'count' => count($batch), 'total' => count($files), 'has_more' => ($offset + 5) < count($files)]);
    }

    public function ajax_create_folder() {
        $path = trailingslashit($_POST['path']) . sanitize_title($_POST['name']);
        if (!file_exists($path)) {
            if (wp_mkdir_p($path)) wp_send_json_success();
            else wp_send_json_error("Permission denied.");
        }
        wp_send_json_error("Exists.");
    }
}
new WooImageMasterSync();