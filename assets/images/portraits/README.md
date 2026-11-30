# Homepage portrait panorama: image assets

These files feed the "The Future of Tech Includes Her" section on `index.php` (`templates/home/portrait-hero.php`).
The portrait list and its text live in `app/services/portraits.php`.

## Current images

`portrait-01` … `portrait-10` are **AI-generated illustrative portraits** made for this
project. They are not photos of real community members. While any of them are on the page,
it shows a short note saying so. Replace them with approved photos when you have them.

## Replace a portrait with a real member photo

1. Get written consent from the person to show their photo on the public website.
2. Crop the photo to **4:5 portrait**, with the face in the upper third.
3. Export two sizes, **360×450** and **640×800**, named after the person or a neutral ID, e.g.:
   ```bash
   cwebp -q 78 -m 6 -metadata none member-aminata-640.png -o member-aminata-640.webp
   cwebp -q 78 -m 6 -metadata none member-aminata-360.png -o member-aminata-360.webp
   # optional, smaller files for modern browsers
   avifenc -q 55 -s 4 member-aminata-640.png member-aminata-640.avif
   avifenc -q 55 -s 4 member-aminata-360.png member-aminata-360.avif
   ```
   `-metadata none` strips GPS/EXIF data. AVIF is optional; WebP is required.
4. Copy the files into this folder.
5. In `app/services/portraits.php`, change the record's `file` (e.g. `member-aminata`), write a
   factual `alt` description, set `tone` to the photo's background colour, set
   `placeholder => false`, and record the consent in `credit`.

A record is skipped if its WebP files are missing. Lists with fewer than 10 portraits are
repeated automatically so the moving ring never shows a gap.

## Change the motion

On the `data-portrait-gallery` element in `templates/home/portrait-hero.php`:

| Attribute | Default | Effect |
|---|---|---|
| `data-loop-seconds` | `90` | Seconds for every portrait to pass once. Larger is slower. |
| `data-hover-factor` | `0.2` | Speed while hovered or focused. `0` stops the ring. |
| `data-direction` | `left` | `left` or `right`. |

The curve shape (card size, spacing, angle, depth) is set by the custom properties at the
top of the `.portrait-showcase` rule in `assets/css/portrait-gallery.css`.
