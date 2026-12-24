# Crown Knitwear Inventory Management System

A web application for the staff of Crown Knitwear Ltd. (Sweater Division), Gazipur. It keeps raw materials, finished products, orders and shipments in one place, and updates the stock automatically when an order moves to the next step.

University project for System Analysis and Design Lab (CSE 3324), IUBAT.

## Features

- Separate login for the Admin and each of the seven sections
- Raw material list with search, filters and stock status
- Orders with products, deadline, shipping details and comments
- Automatic stock updates for each order step
- Production is blocked if there is not enough raw material
- List of finished products that are shipped or waiting to be shipped
- Admin page with stock value, stock movement and restock list

## Built with

- PHP and MySQL (PDO)
- HTML, CSS and JavaScript
- XAMPP (Apache and MySQL)

## How to run

You need XAMPP with PHP 7.4 or newer.

1. Copy the `garments_app` folder into the XAMPP `htdocs` folder (usually `C:\xampp\htdocs`).
2. Open the XAMPP Control Panel. Start **Apache** and **MySQL**.
3. Open http://localhost/phpmyadmin in a browser.
4. Click **Import**, choose `garments.sql` from the project folder, and run it. This creates the `garments` database with sample data.
5. Open http://localhost/garments_app and sign in.

> **Warning:** Importing `garments.sql` again deletes all current data and puts the sample data back.

The database settings are in `connect.php`. They use the XAMPP defaults (user `root`, no password). Change them there if your MySQL is different.

## Demo logins

Choose the correct section on the sign-in page, then enter the username and password.

| Section | Username | Password | Can open |
|---|---|---|---|
| Admin (all sections) | `admin` | `admin123` | All pages |
| Knitting | `knitting` | `staff123` | Dashboard, Raw Materials |
| Yarn & Thread Store | `yarn` | `staff123` | Dashboard, Raw Materials |
| Dyeing | `dyeing` | `staff123` | Dashboard, Raw Materials |
| Trims | `trims` | `staff123` | Dashboard, Raw Materials |
| Hardware Store | `hardware` | `staff123` | Dashboard, Raw Materials |
| Finishing & Packing | `packing` | `staff123` | Dashboard, Finished Products |
| Shipping | `shipping` | `staff123` | Dashboard, Orders |

Material sections see only their own materials. Only the Admin can add a new material.

These passwords are for the demo only. Do not use them on a real server.

## Order steps

| Step | What happens to the stock |
|---|---|
| Placed → In Production | Raw materials are taken out of stock |
| In Production → Completed | Finished products are added to stock |
| Completed → Shipped | Finished products are taken out of stock |
| Shipped → Delivered | No stock change |

## Stock status

| Status | Meaning |
|---|---|
| Restock now | Stock is at or below the reorder level |
| Running low | Stock is above the reorder level, up to 1.5 times that level |
| In stock | Stock is more than 1.5 times the reorder level |

## Project files

| File | Purpose |
|---|---|
| `index.php` | Sign-in page |
| `login.php`, `logout.php` | Sign in and sign out |
| `dashboard.php` | Overview for the signed-in user |
| `admin.php` | Admin statistics |
| `materials.php` | Raw materials |
| `products.php` | Finished products |
| `orders.php` | Order list and new orders |
| `order.php` | Details of one order |
| `functions.php` | Shared rules: access, stock status, order steps |
| `connect.php` | Database connection |
| `header.php`, `footer.php` | Shared layout, styles and scripts |
| `garments.sql` | Database with 12 tables and sample data |

## Common problems

| Problem | What to do |
|---|---|
| "Could not connect to the database" | Start MySQL in XAMPP and check that `garments.sql` is imported |
| "Incorrect section, username or password" | Check that the section matches the username |
| Page shows PHP code or does not open | Start Apache and open the site from `http://localhost`, not by double-clicking the file |

## Known limits

- Users, products, recipes and suppliers can only be changed in the database.
- Material staff can delete a material even if a product recipe uses it.
- Sending the same order step twice can move the order two steps.
- A shipment can be set to Delivered while its order is still Placed.
- When an order is edited, the deadline can be set before the order date.

## Team OK Computer

| Name | ID |
|---|---|
| Ahnaf Shabir Adeeb | 24203330 |
| Somaya Hossain | 24203030 |
| Nirmalya Gopal Banik | 24203259 |
| Fuad Abdullah Arefin | 24203011 |

Submitted to: Fahim Shakil Tamim, Department of Computer Science and Engineering, IUBAT
