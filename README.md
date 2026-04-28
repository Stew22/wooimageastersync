# Woo Image Master Sync (Legacy)

An earlier version of the Woo Image Master Sync plugin. Upload product images from your PC, sync them to WooCommerce products by SKU, and use bulk prefix/suffix tools for filename management.

> **Note:** This is the legacy version of the plugin. For the current maintained version, see the **woo-image-master-sync** repository.

## Features

- **PC Upload Bridge** — Upload image files from your local machine into a server staging area
- **SKU-Based Sync** — Match uploaded images to WooCommerce products by SKU and set them as featured images
- **Server Browser** — Browse and manage staging folder contents from the admin panel
- **Folder Creation** — Create organising subfolders in the staging area
- **Mapping Preview** — Preview the SKU-to-image mapping before committing
- **Safe Sideloading** — Custom sideload helper that copies files from staging to WordPress uploads without `is_uploaded_file()` conflicts

## Requirements

- WordPress 5.8+
- PHP 7.4+
- WooCommerce 6.0+
- Write access to the WordPress uploads directory

## Installation

1. Upload the `wooimageastersync` folder to `/wp-content/plugins/`
2. Activate via **Plugins → Installed Plugins**
3. Go to **Products → Image Sync Master** in the WordPress admin

## Differences from Current Version

This legacy version (`wooimageastersync`) shares the same core functionality as `woo-image-master-sync` but may be missing later improvements, bug fixes, and additional bulk tools added in the current version. Use `woo-image-master-sync` for new installations.

## Author

Domonique Dantu
