# Receipt-checked reviews

New review submissions are scanned locally with Tesseract and Poppler. The first
page must contain the business name, the supplied transaction reference, and a
date with a four-digit year (for example, `12/24/2026` or `December 24, 2026`).
The OCR language is English. References need at least four letters or digits; punctuation
and capitalization do not distinguish new submissions. Matching scans publish
immediately, while unreadable or nonmatching scans must be resubmitted.

Scanning checks text, not receipt authenticity or proof of purchase. Ratings
include these receipt-checked reviews alongside existing admin-verified reviews.
Uploaded files are not retained after scanning. Older pending verification
requests remain available for admin review.

The Sail Dockerfile installs `tesseract-ocr` and `poppler-utils`. After deployment,
rebuild the Sail image and run migrations:

```sh
./vendor/bin/sail build
./vendor/bin/sail up -d
./vendor/bin/sail artisan migrate
```
