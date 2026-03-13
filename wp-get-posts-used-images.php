<?php
/**
* https://ex.local/?check_media=1
* image key word 'sustain'
*/
function get_images_by_search_batch($keyword, $limit = 25, $offset = 0) {

    $args = [
        'post_type'      => 'attachment',
        'post_status'    => 'inherit',
        'posts_per_page' => $limit,
        'offset'         => $offset,
        's'              => $keyword
    ];

    $query = new WP_Query($args);

    $images = [];

    foreach ($query->posts as $img) {

        $images[] = [
            'id'   => $img->ID,
            'name' => $img->post_title
        ];

    }

    return $images;
}


function get_posts_by_image_id($image_id, $post_status = 'publish') {

    global $wpdb;

    $image_id = intval($image_id);

    $sql = "
        SELECT DISTINCT p.ID, p.post_title, p.post_type, p.guid
        FROM {$wpdb->posts} p
        LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
        WHERE 
        (
            p.post_content LIKE %s
            OR p.post_content LIKE %s
            OR (pm.meta_key = '_thumbnail_id' AND pm.meta_value = %d)
            OR (pm.meta_key = '_product_image_gallery' AND FIND_IN_SET(%d, pm.meta_value))
            OR pm.meta_value = %d
        )
        AND p.post_status = %s
    ";

    $prepared = $wpdb->prepare(
        $sql,
        '%wp-image-' . $image_id . '%', // Gutenberg
        '%' . $image_id . '%',          // extra safety
        $image_id,                     // featured image
        $image_id,                     // Woo gallery
        $image_id,                     // meta match
        $post_status
    );

    return $wpdb->get_results($prepared);
}

add_action('init', function () {

    if (!isset($_GET['check_media'])) {
        return;
    }

    set_time_limit(0);

    $keyword = 'sustain';
    $limit   = 25;
    $offset  = isset($_GET['offset']) ? intval($_GET['offset']) : 0;

    $images = get_images_by_search_batch($keyword, $limit, $offset);

    if (empty($images)) {
        echo "Export completed.";
        exit;
    }

    $upload_dir = wp_upload_dir();
    $file = $upload_dir['basedir'] . '/image-usage-report.csv';

    // create or append
    $mode = file_exists($file) ? 'a' : 'w';
    $output = fopen($file, $mode);

    if ($mode === 'w') {
        fputcsv($output, [
            'S.No',
            'Image ID',
            'Image Name',
            'Post Title',
            'Post Type',
            'Post URL',
			'Image URL'
        ]);
    }

    $index = $offset + 1;

    foreach ($images as $image) {

        $posts = get_posts_by_image_id($image['id']);

        if (!empty($posts)) {

            $first = true;

            foreach ($posts as $post) {

                if ($first) {
                    fputcsv($output, [
                        $index++,
                        $image['id'],
                        $image['name'],
                        $post->post_title,
                        $post->post_type,
                        get_permalink($post->ID),
						wp_get_attachment_url($image['id'])
                    ]);
                    $first = false;
                } else {
                    fputcsv($output, [
                        '',
                        '',
                        '',
                        $post->post_title,
                        $post->post_type,
                        get_permalink($post->ID)
                    ]);
                }

            }

        } else {

            fputcsv($output, [
                $index++,
                $image['id'],
                $image['name'],
                'Not Used',
                '',
                ''
            ]);

        }
    }

    fclose($output);

    // next batch
    $next_offset = $offset + $limit;

    wp_redirect(add_query_arg([
        'check_media' => 1,
        'offset' => $next_offset
    ], home_url()));

    exit;

});
