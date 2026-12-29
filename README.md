# FoodLoop Setup

FoodLoop is a website for sharing extra campus food. It is not a phone app.

Food providers choose a category from a dropdown and enter separate pickup start and pickup deadline values. Listings are free by default; **Set a price** reveals an optional per-portion price in MYR. Allergen information is shown with student-facing listings.

## What you need

- PHP 8.1 or newer
- MySQL or MariaDB
- XAMPP is easiest on Windows
- Composer, when cloning the repository or when `vendor` is missing
- A web browser

When you clone this repository, install PHP packages by running `composer install` in the project folder. (A handover ZIP may already include `vendor`.)

## Run on a Windows computer

1. Open the project folder. It should contain `app`, `database`, `public`, and `composer.json`. If you cloned from GitHub and `vendor` is missing, open PowerShell in this folder and run:

   ```powershell
   composer install
   ```

2. Open XAMPP and start **MySQL**. You do not need to start Apache.
3. In PowerShell, while in the project folder, make your private settings file and open it in Notepad:

   ```powershell
   Copy-Item app\config\database.example.php app\config\database.local.php
   notepad app\config\database.local.php
   ```

4. In Notepad, set the database values. For a normal XAMPP setup, use:
   - Host: `127.0.0.1`
   - Port: `3306`
   - Database: `foodloop`
   - User: `root`
   - Password: blank, unless you set one

5. Make your private app key. In PowerShell, run:

   ```powershell
   & 'C:\xampp\php\php.exe' -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
   ```

   PowerShell prints a 64-character key. Select and copy the key only.

   Return to Notepad and find this line in `app\config\database.local.php`:

   ```php
   'app_key' => '',
   ```

   Replace that line with the line below, pasting your copied key between the quotes instead of the placeholder:

   ```php
   'app_key' => 'PASTE_YOUR_64_CHARACTER_KEY_HERE',
   ```

   Save the file. Do not paste the key into GitHub, README files, or messages. If you use your own local database, generate your own key. If multiple people connect to the **same database**, they must use the same key; share it privately, not through GitHub.

6. Open `http://localhost/phpmyadmin/`. Choose **Import** and select `database\schema.sql` for a new database. For an existing database, back it up, then run `& 'C:\xampp\php\php.exe' database\migrate.php`. It applies only the upgrades your database does not have yet.
7. In PowerShell in the project folder, create the sample users and food listings:

   ```powershell
   & 'C:\xampp\php\php.exe' database\seed_demo_users.php
   ```

8. Start the website:

   ```powershell
   & 'C:\xampp\php\php.exe' -S 127.0.0.1:8000 -t public
   ```

   Open `http://127.0.0.1:8000` on that computer. Keep PowerShell open while you use the site.

If XAMPP is in a different folder, change the `C:\xampp\php\php.exe` part in the commands.

### If the database import fails

- Check that **MySQL** is running in XAMPP.
- For a new setup, import `schema.sql` once. Do not run the migrations too.
- If `foodloop` already has tables, do not import `schema.sql` again. Back up the database, then run `database/migrate.php`.
- The listing catalog migration is additive: it preserves each listing, assigns its existing category, adds allergen information and an optional MYR unit price, and defaults every existing listing to free.
- If the error says **Access denied**, use a MySQL user that can make databases and tables. In XAMPP, `root` is often used for local setup.
- Do not delete the database to fix an error. Ask for the full red error message and the MySQL or MariaDB version.

## Run on Mac or Linux

Install PHP 8.1+ with `pdo_mysql` and `mbstring`, plus MySQL or MariaDB. Open a terminal in the FoodLoop folder and run:

```sh
cp app/config/database.example.php app/config/database.local.php
php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
```

Open `app/config/database.local.php` in a text editor. Add your database details. Copy the 64-character key printed by PHP and replace `'app_key' => '',` with `'app_key' => 'PASTE_YOUR_64_CHARACTER_KEY_HERE',`, using your copied key instead of the placeholder. Save the file. Generate your own key for your own local database; if you use a shared database, everyone using it must use the same key and share it privately, never in GitHub.

Then run:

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

## Run the tests

Start MySQL, then run this from the project folder:

```powershell
& 'C:\xampp\php\php.exe' tests\run.php
```

The tests use their own `foodloop_test` database and a temporary copy of the app. Your data and settings are not touched. If your MySQL is not on port 3306 with user `root` and no password, set `FOODLOOP_TEST_PORT`, `FOODLOOP_TEST_USER` and `FOODLOOP_TEST_PASS` first.

## For the team

- Each person must create their own `app/config/database.local.php` from `app/config/database.example.php`; local database settings and `app_key` are not shared through GitHub.
- Keep `app_key` private. The setup steps above explain how to generate it and when a team needs to share the same key.
- After cloning the repository, run `composer install` from the project directory if the `vendor` folder is missing.
- Report files are not in the ZIP because they have team names and student IDs. Share them separately only with the right people.
- Main code is in `app`, `database`, and `public`.

### How to work together on GitHub

Three kinds of branch (a branch is a separate copy of the code):

- `main`: the tested, final version.
- `develop`: where everyone's work is put together.
- `feature/...`: your own space for one task.

**Never change `main` or `develop` directly.** Work on a `feature/...` branch.

#### Owner: add a member (once)

On GitHub, open **Settings**, then **Collaborators**, then **Add people**. Enter the member's GitHub username. The member must accept the invitation.

#### Member: get the project (once)

```powershell
git clone https://github.com/Cavennnn/CSE6214-Software-Engineering-Fundamentals---Group-Project.git
cd CSE6214-Software-Engineering-Fundamentals---Group-Project
composer install
```

Then set up the app using the steps near the top of this page.

#### Step 1: get the latest code and make your branch

Change `your-task` to a short name for your work.

```powershell
git switch develop
git pull origin develop
git switch -c feature/your-task
```

#### Step 2: change the code and test it

Edit the files and check the website. Then start MySQL and run the tests. The last line should say `0 failed`.

```powershell
& 'C:\xampp\php\php.exe' tests\run.php
```

#### Step 3: upload your work

`git status` lists the files you changed. Add each one you want to share.

```powershell
git status
git add path\to\your-file
git commit -m "Say what you changed"
git push -u origin feature/your-task
```

#### Step 4: ask to add it to the team code

1. Open the repository on GitHub and click **Compare & pull request**.
2. Change **base** to `develop`.
3. Click **Create pull request**.
4. A teammate or the owner checks it and clicks **Merge pull request**.
5. Tell the group that new code is ready.

#### Everyone: see the latest code

```powershell
git switch develop
git pull origin develop
```

If you are in the middle of your own task, stay on your branch, commit your work, then run `git pull origin develop`.

If the app says the database needs an upgrade, back up your database and run `& 'C:\xampp\php\php.exe' database\migrate.php`.

#### Owner: update `main`

When `develop` is tested and working, create a pull request with **base** `main` and **compare** `develop`, then merge it.

#### Please remember

- Do not upload `database.local.php`, passwords, keys or report files.
- Agree who is changing which file, so two people do not edit the same lines.
- If Git says there is a **conflict**, stop and ask the team for help.
