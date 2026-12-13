<!-- book a table -->

<!-- database book a table -->

create a table names as tables in the database of zaika1_db fields are as follow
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

Fix the database insertion issue. Ensure the booking form correctly connects to zaika1_db and inserts all booking data into user_input. Verify and fix the database connection, setup_db.sql, table columns, form fields, POST data and SQL INSERT query. Use prepared statements and log database errors. Show booking success only after successful insertion. Do not change the existing design or functionality 

<!-- book a table method -->

When a user clicks the Book a Table button, verify the booking and save it in the database. Allow only one active booking per phone number at a time. Prevent duplicate bookings using IP address and phone number.

<!-- rate limiting method -->

If a user clicks the booking button 5 times within 1 minute, block them for 1 minute and show this message above the form: "Too many attempts! You are temporarily blocked from booking for 1 minute. Please try again later"
If the same user repeats this behavior after the first block, increase the blocking time to 10 minutes. Automatically unblock users after the timeout. Implement all restrictions on the backend to prevent bots and duplicate database entries.

When a user books a table get them a table. If the user again tries to book another table again at the same time with same phone number and IP address send a message above the form that you already have a table. If again user tries the same way wrongly 5 times in one minute block that phone number for 30 seconds. Remember that a user only books a table once in 5 hours with same IP address and phone number.


