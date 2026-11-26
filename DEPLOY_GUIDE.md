# Smart Food Nutrition — Render Deployment Guide

Everything in this folder runs directly on **Render** (PHP 8.2 + Apache via Docker) with a cloud **MySQL** database.

---

## Step 1: Set Up a Free Cloud MySQL Database
Create a free MySQL database on **Aiven**, **TiDB Cloud**, or **Railway**:
1. Create a database named `smart_food_nutrition`.
2. Import `schema.sql` into the database.
3. Save your connection details: `DB_HOST`, `DB_PORT`, `DB_USER`, `DB_PASS`, `DB_NAME`.

---

## Step 2: Push This Folder to GitHub (from VS Code)
1. Open this folder in **VS Code** (`File` → `Open Folder...`).
2. Open VS Code Terminal (`Ctrl + `` `) and run:
   ```bash
   git init
   git add .
   git commit -m "Ready for Render deployment"
   git branch -M main
   git remote add origin https://github.com/<your-username>/<your-repo>.git
   git push -u origin main
   ```

---

## Step 3: Deploy on Render
1. Go to [Render Dashboard](https://dashboard.render.com/) → **New +** → **Web Service**.
2. Connect your GitHub repository.
3. Settings:
   - **Root Directory:** *(leave blank)*
   - **Runtime:** `Docker` *(auto-detected from `Dockerfile`)*
   - **Instance Type:** `Free`
4. Add **Environment Variables**:
   - `DB_HOST` = your MySQL host
   - `DB_PORT` = `3306` *(or your provider's port)*
   - `DB_USER` = your MySQL username
   - `DB_PASS` = your MySQL password
   - `DB_NAME` = `smart_food_nutrition`
   - `DB_SSL` = `true` *(set `false` if your MySQL host does not require TLS)*
5. Click **Create Web Service**.
6. Once deployed, open `https://<your-service>.onrender.com` — it will automatically route to `login.php` (or `dashboard.php` if logged in).

---

## Step 4: Create Your First Admin User
1. Register a user at `/register.php`.
2. Run this in your cloud MySQL console:
   ```sql
   UPDATE users SET Role = 'Admin' WHERE EmailAddress = 'your-email@example.com';
   ```
