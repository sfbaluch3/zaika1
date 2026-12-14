<!-- book a table

<!-- database book a table -->

<!-- create a table names as tables in the database of zaika1_db fields are as follow
id(int auto-increment)
table_number(int)
seats(int)
status(varchar)

insert 10 tables in tables table. Table 1 to Table 10.

create a table names as user_input in the database of zaika1_db fields are as follow
id(int auto-increment)
table_id(int)
full_name(varchar)
phone_number(varchar)
date(varchar)
time(varchar)
guests(varchar)
session_id(varchar)
status(varchar)

create a table inside the database named the table field_login_attempt fields are as follow :
id(int,auto-increment),phone(varchar),session_id(varchar),ipaddress(varchar),login_time(timestamp),login_attempt(int),block_count(int),blocked_until(timestamp)

from book a table page collect the all data and insert into user_input

Fix the database insertion issue. Ensure the booking form correctly connects to zaika1_db and inserts all booking data into user_input. Verify and fix the database connection, setup_db.sql, table columns, form fields, POST data and SQL INSERT query. Use prepared statements and log database errors. Show booking success only after successful insertion. Do not change the existing design or functionality  -->

<!-- book a table method -->

<!-- When a user clicks the Book a Table button, verify the booking and save it in the database. Allow only one active booking per phone number at a time. Prevent duplicate bookings using IP address and phone number. -->

<!-- rate limiting method -->

<!-- If a user clicks the booking button 5 times within 1 minute, block them for 1 minute and show this message above the form: "Too many attempts! You are temporarily blocked from booking for 1 minute. Please try again later"
If the same user repeats this behavior after the first block, increase the blocking time to 10 minutes. Automatically unblock users after the timeout. Implement all restrictions on the backend to prevent bots and duplicate database entries.

When a user books a table get them a table. If the user again tries to book another table again at the same time with same phone number and IP address send a message above the form that you already have a table. If again user tries the same way wrongly 5 times in one minute block that phone number for 30 seconds. Remember that a user only books a table once in 5 hours with same IP address and phone number. -->



Modern Restaurant Table Booking & Food Ordering Website

Database Name: zaika1_db

Redesign the complete Book Table section with a beautiful, premium restaurant-style design using dark green (#12372A), elegant golden (#D4AF37), cream (#FFF8E7), and white (#FFFFFF) colours, with attractive fonts, stylish buttons, rounded cards, smooth animations, and professional layouts. When a customer clicks the Book Table button, first open a separate Customer Information Form displaying Full Name, Phone Number, Booking Date, and Booking Time. After filling in all required information, the customer clicks the golden "Continue" button, which must validate the information and smoothly move to the next booking step without reloading or getting stuck. At the top of the booking page, display an attractive interactive progress bar with four steps: Customer Information → Select Your Table → Food Menu → Confirm Booking, highlighting the current step in golden colour. In the second step, display 10 beautifully designed interactive restaurant tables in a professional top-view floor layout, showing each table number, seating capacity, and availability status. Customers must be able to touch or click any available table to open its details and select it according to their seating requirements. Show available tables in green, booked tables in red, and the selected table in golden colour. After selecting a table, display a working golden "Continue to Menu" button to move to the third step. Open a separate attractive Food Menu page where customers can browse food categories, view food images and prices, select multiple items, adjust quantities, and add them to their cart. Finally, display a complete booking summary with customer details, selected table, date, time, food items, and total price, followed by a working "Confirm Reservation" button. Make every Next, Back, Continue, and Confirm button fully functional, preserve all previously entered information when moving between steps, and ensure the progress bar updates correctly. Connect the complete process to the existing database and verify table availability before saving the reservation. Give every step a beautiful and distinct layout while maintaining the same green and golden colour theme. Important: Ensure the exact same design, colours, fonts, layouts, and booking functionality work on both localhost and the live GitHub website. Check all file paths, CSS and JavaScript links, and page navigation for live deployment. Do not use localhost-specific paths or create a separate live design. Test the complete booking process on both environments and make sure all steps work correctly.




5. Database – zaikaa_db

Use the existing MySQL database zaikaa_db and maintain these database tables:

1. table_options

Store table categories and seating options using id INT AUTO_INCREMENT PRIMARY KEY, table_name VARCHAR(100), seats INT, table_count INT, is_custom TINYINT(1), status TINYINT(1), and created_at DATETIME.

2. bookings

Store customer reservations using id INT AUTO_INCREMENT PRIMARY KEY, booking_code VARCHAR(50) UNIQUE, customer_name VARCHAR(150), phone VARCHAR(20), ip_address VARCHAR(45), table_option_id INT, custom_persons INT, booking_date DATE, booking_time TIME, status VARCHAR(30), session_id VARCHAR(128), created_at DATETIME, and updated_at DATETIME.

3. reserved_slots

Manage reserved tables and time slots using id INT AUTO_INCREMENT PRIMARY KEY, booking_id INT, booking_date DATE, booking_time TIME, table_option_id INT, reserved_count INT, status VARCHAR(20), and created_at DATETIME.

4. booking_requests

Store booking modification and cancellation requests using id INT AUTO_INCREMENT PRIMARY KEY, booking_id INT, customer_name VARCHAR(150), phone VARCHAR(20), request_type VARCHAR(30), message TEXT, status VARCHAR(30), created_at DATETIME, and updated_at DATETIME.

5. booking_sessions

Manage customer sessions using id INT AUTO_INCREMENT PRIMARY KEY, session_id VARCHAR(128) UNIQUE, ip_address VARCHAR(45), created_at DATETIME, expires_at DATETIME, and status TINYINT(1). Expire sessions automatically after 60 minutes without deleting existing bookings.

6. booking_settings

Store restaurant configuration using id INT AUTO_INCREMENT PRIMARY KEY, setting_key VARCHAR(100) UNIQUE, setting_value VARCHAR(255), and updated_at DATETIME.

7. restaurant_tables

Store 10 individual restaurant tables with unique table numbers, seating capacities, and active status.

8. menu_items

Store food names, descriptions, images, categories, prices, and availability.

9. booking_food_items

Store selected food items, booking IDs, quantities, item prices, and subtotals.

Connect all database tables using appropriate primary keys, foreign keys, and indexes.








Create a complete table booking form with the following options and functionality:

First, show table selection options: Single Person, Couple, 2 Seats, 3 Seats, Overall Table, 2 Tables, 3 Tables, and Customize for Party.

After table selection, show a date and time picker. Display all previously booked dates and time slots for the selected table. Show a red warning message: "Please select another date or time. This table is already booked."

Next, collect the customer's Name and Phone Number.

When the user clicks the "Book Your Table" button, check whether their IP address already exists in the booking database. Each IP address can book only one table. If the IP is already saved, reject the booking and display an appropriate message. If the IP is not registered, save the booking details and display: "Thank you for booking! Please save or print your booking confirmation."

After successful booking, redirect the user to the Home Page.

On the Home Page, create a message box where customers can request table updates or cancellations.

Reset booking session IDs every hour so new users can start fresh, but never delete existing booking records or bypass the IP-based booking restrictions. Validate all bookings on the server side and prevent duplicate bookings.
 
