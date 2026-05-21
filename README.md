# Mail Management System

## Prerequisites
- **XAMPP** (or any PHP/MySQL stack) installed on your Windows machine.

## Setup Instructions

### 1. Database Setup
1. Open XAMPP Control Panel and Start **Apache** and **MySQL**.
2. Open your browser and go to `http://localhost/phpmyadmin`.
3. Click **New** in the sidebar.
4. Enter `mail_tracker` as the database name and click **Create**.
5. Select the newly created `mail_tracker` database.
6. Click the **Import** tab at the top.
7. Click **Choose File** and select the `mail_tracker.sql` file from this project folder.
8. Click **Import** at the bottom of the page.

### 2. Configuration
1. Open the `db.php` file in this project.
2. Check the database credentials:
    ```php
    $user = 'root'; 
    $pass = '2001'; // Default XAMPP password is usually empty string ''
    ```
    - If your XAMPP MySQL password is empty (default), change `$pass = '2001';` to `$pass = '';`.
    - If you have a different password, update it accordingly.

### 3. Running the Application
1. Ensure this project folder `MailManagementSystem` is inside your XAMPP `htdocs` folder (e.g., `C:\xampp\htdocs\MailManagementSystem`).
2. Open your browser and visit:  
   [http://localhost/MailManagementSystem](http://localhost/MailManagementSystem)
3. You will be redirected to the Login page.

## Usage
1. **Register**: Create a new account via the "Register" link.
2. **Approval**: New accounts require approval. 
    - Since there is no default admin, you can manually approve a user in the database:
      - Go to phpMyAdmin > `users` table.
      - Edit your user row and set `is_approved` to `1` and `role` to `admin` (if you want admin features).
3. **Login**: Use your email and password to log in.
