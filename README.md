# FoodLoop Setup

FoodLoop is a website for sharing extra campus food. It is not a phone app.

Food providers choose a category from a dropdown and enter separate pickup start and pickup deadline values. Listings are free by default; **Set a price** reveals an optional per-portion price in MYR. Allergen information is shown with student-facing listings.

## What you need

- PHP 8.1 or newer
- MySQL or MariaDB
- XAMPP is easiest on Windows
- A web browser

The ZIP has the PHP code it needs in the `vendor` folder.

## Run on a Windows computer

1. Unzip the handover file to a new folder, for example `C:\FoodLoop`. Open that folder. You are in the right place if it shows `app`, `database`, `public`, and `vendor`.
2. Open XAMPP. Start **MySQL**. You do not need to start Apache.
3. Open PowerShell in the FoodLoop folder. Copy the sample setup file:

   ```powershell
   Copy-Item app\config\database.example.php app\config\database.local.php
   ```

4. Open `app\config\database.local.php`. Set your MySQL user and password. For normal XAMPP, use:
   - Host: `127.0.0.1`
   - Port: `3306`
   - Database: `foodloop`
   - User: `root`
   - Password: blank, unless you set one

   Make a private app key:

   ```powershell
   & 'C:\xampp\php\php.exe' -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
   ```

   Copy the 64-character result into `app_key` in the setup file. This key signs pickup codes. Do not share it or add it to Git.

   Open `app\config\database.local.php` and find:

   ```php
   'app_key' => '',
   ```

   Put the key you just made between the quotes:

   ```php
   'app_key' => 'PASTE_YOUR_64_CHARACTER_KEY_HERE',
   ```

   Replace the example text with your real key, then save the file.

5. Open `http://localhost/phpmyadmin/`. Choose **Import** and import `database\schema.sql` for a new installation. For an existing installation, back up the database and apply each migration that has not already been used, in order: `database\migrations\20261222_collection_verification.sql`, then `database\migrations\20261226_listing_catalog.sql`. The listing migration preserves existing listings and converts their category names into selectable categories.
6. Make sample users and food listings:

   ```powershell
   & 'C:\xampp\php\php.exe' database\seed_demo_users.php
   ```

7. Start the website:

   ```powershell
   & 'C:\xampp\php\php.exe' -S 127.0.0.1:8000 -t public
   ```

   Open `http://127.0.0.1:8000` on that computer. Keep PowerShell open while you use the site.

If XAMPP is in a different folder, change the `C:\xampp\php\php.exe` part in the commands.

### If the database import fails

- Check that **MySQL** is running in XAMPP.
- For a new setup, import `schema.sql` once. Do not import the migration files too.
- If `foodloop` already has tables, do not import `schema.sql` again. Back up the database, then apply only migration files that have not been used.
- The listing catalog migration is additive: it preserves each listing, assigns its existing category, adds allergen information and an optional MYR unit price, and defaults every existing listing to free.
- If the error says **Access denied**, use a MySQL user that can make databases and tables. In XAMPP, `root` is often used for local setup.
- Do not delete the database to fix an error. Ask for the full red error message and the MySQL or MariaDB version.

## Run on Mac or Linux

Install PHP 8.1+ with `pdo_mysql` and `mbstring`, plus MySQL or MariaDB. Open a terminal in the FoodLoop folder and run:

```sh
cp app/config/database.example.php app/config/database.local.php
php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
```

Add your database details and the new key to `app/config/database.local.php`. Then run:

```sh
mysql -u root -p < database/schema.sql
php database/seed_demo_users.php
php -S 127.0.0.1:8000 -t public
```

Open `http://127.0.0.1:8000` on that computer. If the `vendor` folder is missing, run `composer install`.

## Open it on a phone

The website runs on a computer. The phone opens it in a browser.

1. Connect the phone and computer to the same Wi-Fi.
2. Start the website from the project folder:

   **Windows:**

   ```powershell
   & 'C:\xampp\php\php.exe' -S 0.0.0.0:8000 -t public
   ```

   **Mac or Linux:**

   ```sh
   php -S 0.0.0.0:8000 -t public
   ```

   Keep the terminal open. If Windows asks, allow PHP on **Private** networks only.
3. Find the computer's Wi-Fi IP address:
   - Windows: run `ipconfig`; find **IPv4 Address**.
   - Mac: run `ipconfig getifaddr en0`.
   - Linux: run `hostname -I`.
4. On the phone, open `http://COMPUTER-IP:8000`, replacing `COMPUTER-IP` with that address.
   If Windows did not show a firewall prompt and the phone cannot connect, run this once in **PowerShell as Administrator**:

   ```powershell
   New-NetFirewallRule -DisplayName 'FoodLoop Local Web' -Direction Inbound -Protocol TCP -LocalPort 8000 -RemoteAddress LocalSubnet -Action Allow -Profile Private
   ```

   This only allows local-network connections to the website port; no phone settings need to change.
5. To add a shortcut:
   - **iPhone:** open the site in Safari. Tap **Share**, then **Add to Home Screen**.
   - **Android:** open the site in Chrome. Tap **⋮**, then **Add to Home screen**.

The shortcut is not a real phone app. The computer must stay on. The phone must stay on the same Wi-Fi.

Some campus or guest Wi-Fi networks block devices from connecting to each other. If the firewall rule is in place and the phone still cannot connect, use a private Wi-Fi network that allows local device connections.

QR collection verification works over this local HTTP address; it does not use browser camera permissions, live video, certificates, or external hosting. On the provider's **Confirm Collection** page, **Take QR Photo** opens the phone's native camera/photo picker, while **Choose QR Image** opens image selection. The selected image is decoded locally with the vendored `html5-qrcode` library and is not uploaded. The provider can instead enter the short pickup code shown beneath the student's QR code.

After a student reserves food, open **My pickups** to view the one-time QR code and pickup code. The provider scans or enters one of these, reviews the reservation, and presses **Confirm Collection** to complete the handoff. A completed, cancelled, or expired reservation cannot be verified again.

Do not share the PHP test server with the public internet. Do not set up router port forwarding.

## Sample accounts

The seed tool makes these test accounts. The password for all is `FoodLoopDemo123!`.

| Role | Email |
| --- | --- |
| Student / Staff | `student@foodloop.local` |
| Food provider | `provider@foodloop.local` |
| Coordinator | `coordinator@foodloop.local` |
| Admin | `admin@foodloop.local` |

These are only for local tests. Change or remove them before a public launch.

## For the team

- Each person must create their own `app/config/database.local.php` from `app/config/database.example.php`; local database settings and `app_key` are not shared through GitHub.
- Keep `app_key` private. Apps that use the same database must use the same key to check old pickup QR codes.
- After cloning the repository, run `composer install` from the project directory if the `vendor` folder is missing.
- Report files are not in the ZIP because they have team names and student IDs. Share them separately only with the right people.
- Main code is in `app`, `database`, and `public`.

### Contributing changes to GitHub

The repository is public, so anyone can clone and read it. A team member needs write access to push changes; the repository owner can grant it in **Settings > Collaborators**.

Use a feature branch and a pull request so changes can be reviewed before they go into `main`. From the project directory:

```powershell
git switch main
git pull origin main
git switch -c feature/your-change
```

Make and test your changes, then stage only the files you intend to share, commit, and push the branch:

```powershell
git status
git add path\to\changed-file
git commit -m "Describe your change"
git push -u origin feature/your-change
```

On GitHub, open a pull request from `feature/your-change` into `main`. After it is reviewed and merged, update your local `main` before starting another change:

```powershell
git switch main
git pull origin main
```

Do not commit `app/config/database.local.php`, credentials, or private reports to the repository.
