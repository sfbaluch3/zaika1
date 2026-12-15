zaikaa restaurant – table booking system

database name: zaika1_db

build a smart, secure, professional, and fully responsive restaurant table reservation system.

colour theme and design

use only dark green (#12372a), golden (#d4af37), soft cream (#fff8e7), white (#ffffff), light green (#e8f0e9), red (#d9534f), and dark text (#292321).

use georgia font for headings and arial font for normal text. use dark green headings, golden buttons, cream backgrounds, white forms, green available indicators, and red booked indicators.

book table hero section

create a beautiful booking section with a soft cream background, width 100%, and padding top and bottom 60px.

heading: reserve your table (36px, dark green, georgia).

description: book your favorite table at zaikaa restaurant and enjoy a wonderful dining experience with your family and friends. (14px, grey, center aligned).

add a beautiful restaurant image showing elegant dining tables and a comfortable restaurant environment.

booking progress section

show two booking steps: select your table and customer information.

use golden colour for the current step and light grey colour for the next step, with a progress line between them. update the progress automatically when customers move between sections.

table selection section – first step

IMPORTANT: when customers open the book table section, show the table selection section first. do not show the customer information form before table selection.

create a separate cream section with 60px top and bottom padding.

heading: choose your table (34px, dark green, georgia).

description: select a comfortable table according to your group size and enjoy your time at zaikaa restaurant.

display all 10 restaurant tables in a clean responsive grid with 3 or 4 tables per row. use white cards with table number and seating capacity.

table seating:

table 1: 2 seats. table 2: 2 seats. table 3: 4 seats. table 4: 4 seats. table 5: 4 seats. table 6: 6 seats. table 7: 6 seats. table 8: 8 seats. table 9: 8 seats. table 10: 10 seats.

show a status guide above the tables:

available: green. booked: red. selected: golden.

allow customers to select only one available table at a time. booked tables must be disabled and impossible to select.

show the selected table number and seating capacity clearly.

add a continue button with golden background and dark green text.

when customers select an available table and click continue, open the customer information form.

customer information form – second step

IMPORTANT: show this form only after the customer has selected an available table and clicked continue.

create a white form with 550px width, 35px padding, 8px border radius, and a light box shadow.

heading: enter your details (26px, dark green, georgia).

description: please fill in your booking information to continue.

add these required fields:

full name (enter your full name). phone number (enter your phone number). booking date. booking time.

use dark green bold labels, white input backgrounds, light golden borders, and 4px border radius.

add a back button with dark green background and white text, and a confirm booking button with golden background and dark green text.

when customers click back, return to table selection without losing their selected table or any entered information.

when customers click confirm booking, verify availability again and save the complete reservation in the database.

critical live booked and available table status

use zaika1_db as the single source of truth for table availability.

when customer a successfully books table 3, immediately save the booking in the bookings table and its reservation in reserved_slots.

when customer b or any other visitor opens the same booking date and time, fetch the latest reservation records directly from the database.

if table 3 is already booked, customer b must see a clearly visible red "booked" label beside table 3. that table must be disabled and cannot be selected.

show green "available" for free tables and golden "selected" for the customer's chosen table.

implement ajax polling every 3–5 seconds so all visitors see updated table statuses without refreshing the page.

always fetch fresh database records. never use hardcoded frontend availability, session-only booking data, or outdated cached statuses.

if the database request fails, never show all tables as available. display a simple customer-friendly loading or error message.

automatically make cancelled or fully expired reservations available again when no other active reservation exists.

always check availability on the backend before confirming a reservation. use secure database transactions and concurrency-safe locking to prevent two customers from booking the same table at the same time.

test this using two separate browsers or devices: customer a books table 3, then customer b opens the same date and time. customer b must see table 3 as red "booked" and disabled.

booking functionality

connect the complete booking system with the existing mysql database zaika1_db.

save customer name, phone number, booking date, booking time, selected restaurant table, ip address, and booking status.

check availability according to the selected booking date and time.

prevent duplicate and overlapping reservations for the same table.

keep customer information and selected table saved throughout the booking process.

make all continue, back, and confirm booking buttons work correctly.

display a successful booking message only after the reservation has been saved successfully.

database structure – zaika1_db

use the existing mysql database zaika1_db. create the following tables if they do not already exist.

restaurant_tables

id (int, auto_increment, primary key), table_number (varchar(50), unique), seats (int), status (tinyint(1)).

bookings

id (int, auto_increment, primary key), booking_code (varchar(50), unique), customer_name (varchar(150)), phone (varchar(20)), ip_address (varchar(45)), restaurant_table_id (int), booking_date (date), booking_time (time), status (varchar(30)), created_at (datetime), updated_at (datetime).

connect restaurant_table_id with restaurant_tables using a foreign key.

reserved_slots

id (int, auto_increment, primary key), booking_id (int), restaurant_table_id (int), booking_date (date), booking_time (time), reservation_end_time (time), status (varchar(20)), created_at (datetime).

connect booking_id with bookings and restaurant_table_id with restaurant_tables using foreign keys.

table_booking_attempts

id (int, auto_increment, primary key), booking_id (int), ip_address (varchar(45)), booking_time (timestamp), booking_attempt (int).

booking_settings

id (int, auto_increment, primary key), setting_key (varchar(100), unique), setting_value (varchar(255)), updated_at (datetime).

store restaurant settings, reservation duration, and booking preferences.

automatic database table creation and insertion

automatically create all required database tables inside zaika1_db if they do not already exist.

automatically insert all 10 restaurant tables into restaurant_tables with their exact table numbers and seating capacities:

table 1: 2 seats, table 2: 2 seats, table 3: 4 seats, table 4: 4 seats, table 5: 4 seats, table 6: 6 seats, table 7: 6 seats, table 8: 8 seats, table 9: 8 seats, table 10: 10 seats.

use unique table numbers and safe insert or update logic to prevent duplicate records.

never delete existing tables, bookings, or reservation history.

load all 10 tables directly from the database when the table selection section opens. do not use hardcoded frontend table data.

verify that all 10 tables are successfully inserted before displaying the table selection section.

ensure all primary keys, foreign keys, indexes, and database relationships work correctly.

ip-based booking control and rate limiting

implement secure ip-based booking restrictions.

each ip address can have only one active confirmed reservation.

if the same ip attempts another booking, display: "you have already booked a table. please try again later."

temporarily block that ip for one minute.

limit customers to 5 booking attempts per minute. if exceeded, block the ip for one minute and display: "please try again after 1 minute."

perform all ip