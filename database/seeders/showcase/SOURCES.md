# Showcase seed images: sources

The product photos of `ShowcaseSeeder` (the preview environment's synthetic demo data) are **generated at seed time by code in
this repository**: `database/seeders/ShowcaseImages.php` draws every picture with PHP's GD extension (shapes, gradients and a floor
shadow on a plain backdrop), and the application's own upload pipeline (`App\Support\ProductPhotos`) then validates, re-encodes
and stores the full size and the thumbnail, exactly as for a photo uploaded by a user.

- No third-party, stock or AI-generated image is used or downloaded. No image file is committed; nothing is fetched from the network.
- The pictures show generic objects only: no text, brand, logo, person or real product.
- Licence: the same as the repository's own licence, because the images are an output of this repository's code.
- The catalogue (company, client, supplier and product names) is invented, with `.example.test` addresses and tax numbers that start
  with `00`, which no real number does. See `database/seeders/ShowcaseCatalog.php`.
