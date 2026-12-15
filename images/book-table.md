
book table section – zaikaa restaurant

database name: zaika1_db

redesign the complete book table section with a simple, elegant, and professional restaurant design. use dark green (#12372A), golden (#D4AF37), soft cream (#FFF8E7), white (#FFFFFF), and dark text (#292321) colours throughout this section.

use georgia font for headings and arial font for normal text. keep the design clean, beautiful, and fully responsive.

book table hero section

create a beautiful booking section with a soft cream background, width 100%, and padding top and bottom 60px.

write a heading (reserve your table) with font size 36px, dark green colour, and georgia font family.

below this heading write a description (book your favorite table at zaikaa restaurant and enjoy a wonderful dining experience with your family and friends.) with font size 14px, grey colour, and text align center.

add a beautiful restaurant image showing elegant dining tables and a comfortable restaurant environment.

booking progress section

create a simple progress section at the top of the booking form.

show two booking steps with their names (customer information) and (select your table).

use golden colour for the current step and light grey colour for the next step. add a simple line between both steps. when customers move to the next step, update the progress line and highlight the selected step in golden colour.

customer information form section

create a beautiful customer information form with a white background, width 550px, padding 35px, border radius 8px, and a light box shadow.

write a heading (enter your details) with font size 26px, dark green colour, and georgia font family.

below this heading write a short description (please fill in your booking information to continue.)

add a full name input field with placeholder (enter your full name), a phone number input field with placeholder (enter your phone number), a booking date field to select the reservation date, and a booking time field to select the preferred dining time.

all field labels should have font size 13px, dark green colour, and bold font weight. input fields should have white backgrounds, light golden borders, and border radius 4px.

below all fields add a button (continue) with golden background, dark green text, font size 14px, and padding 13px 30px.

when customers click continue, check that all information is entered correctly. save the information and open the table selection section without losing any details.

table selection section

create a separate table selection section with a soft cream background, width 100%, and padding top and bottom 60px.

write a heading (choose your table) with font size 34px, dark green colour, and georgia font family.

below this heading write a description (select a comfortable table according to your group size and enjoy your time at zaikaa restaurant.) with font size 14px, grey colour, and text align center.

create 10 beautiful restaurant tables in a simple and clean grid layout. display 3 or 4 tables in each row with proper spacing.

show every table inside a white card with a simple table design, table number, and seating capacity.

table 1 should have 2 seats, table 2 should have 2 seats, table 3 should have 4 seats, table 4 should have 4 seats, table 5 should have 4 seats, table 6 should have 6 seats, table 7 should have 6 seats, table 8 should have 8 seats, table 9 should have 8 seats, and table 10 should have 10 seats.

use soft green colour for available tables, muted red colour for booked tables, and golden colour for the selected table.

above the table cards add a small status guide showing available, booked, and selected with their respective colours.

customers should be able to click or touch any available table to select it. when a customer selects a table, show its table number and seating capacity.

do not allow customers to select booked tables. allow only one table to be selected at a time.

below the table cards add a button (back) with dark green background and white text. add another button (confirm table) with golden background and dark green text.

when customers click back, return to the customer information form with all previously entered information saved.

when customers click confirm table, save the selected table and all booking information in the database.

booking functionality

connect the complete booking form and table selection section with the existing mysql database named zaika1_db.

save customer name, phone number, booking date, booking time, selected restaurant table number, ip address, and booking status.

check table availability according to the selected booking date and time before confirming the reservation.

do not allow customers to select booked tables or create duplicate bookings for the same table at overlapping times.

keep customer information saved when moving between the form and table selection section.

make all continue, back, and confirm table buttons work correctly.

display a successful booking message after the table has been saved successfully.

database structure – zaika1_db

use the existing mysql database zaika1_db. create and maintain the following database tables.

restaurant_tables

create a table with id (int, auto_increment, primary key), table_number (varchar(50), unique), seats (int), and status (tinyint(1)).

store all 10 restaurant tables with their seating capacity. use status to show whether a table is active or inactive.

bookings

create a table with id (int, auto_increment, primary key), booking_code (varchar(50), unique), customer_name (varchar(150)), phone (varchar(20)), ip_address (varchar(45)), restaurant_table_id (int), booking_date (date), booking_time (time), status (varchar(30)), created_at (datetime), and updated_at (datetime).

store all customer information and confirmed booking details. connect restaurant_table_id with the restaurant_tables table using a foreign key.

reserved_slots

create a table with id (int, auto_increment, primary key), booking_id (int), restaurant_table_id (int), booking_date (date), booking_time (time), reservation_end_time (time), status (varchar(20)), and created_at (datetime).

manage reserved tables and booking time slots. connect booking_id with bookings and restaurant_table_id with restaurant_tables using foreign keys.

table_booking_attempts

create a table with id (int, auto_increment, primary key), booking_id (int), ip_address (varchar(45)), booking_time (timestamp), and booking_attempt (int).

store customer booking attempts according to ip address. keep this information separate from customer registration because no signup or user account is required.

booking_settings

create a table with id (int, auto_increment, primary key), setting_key (varchar(100), unique), setting_value (varchar(255)), and updated_at (datetime).

store restaurant settings, including reservation duration and other booking preferences.

ip-based booking control and rate limit

implement a secure table reservation system with ip-based booking control. create a database table called table_booking_attempts containing id (int, auto_increment, primary key), booking_id (int), ip_address (varchar(45)), booking_time (timestamp), and booking_attempt (int). do not include any signup or user registration id.

before confirming a reservation, verify the customer's ip address against existing booking records. each ip address can have only one active confirmed reservation. if the same ip attempts another booking, display "you have already booked a table. please try again later." and restrict further booking attempts from that ip for 1 minute.

limit customers to 5 booking attempts per minute. if this limit is exceeded, temporarily block the ip for 1 minute and display "please try again after 1 minute."

show a red "booked" indicator on reserved tables and a green "available" indicator on free tables. keep these statuses updated for every visitor.

when a reservation is cancelled, release the table automatically if no other booking exists. also, once the reservation date and time have passed, automatically release the table and change its status to "available".

use the existing database tables, perform all booking and security checks on the backend, protect previous bookings, keep ip restrictions active after sessions expire, and prevent duplicate or overlapping table reservations.

table availability and booking security

show a red booked indicator on reserved tables and a green available indicator on free tables.

update table availability according to the selected booking date and time for every visitor.

check table availability again on the server before saving a booking.

prevent duplicate bookings and overlapping reservations for the same table.

when a reservation is cancelled, release the table automatically if no other active booking exists.

keep ip-based booking restrictions active even after the customer session expires.

use secure database queries and transactions when confirming bookings. protect existing booking records and do not delete previous booking information.

automatic table availability after booking time

automatically change the table status from booked to available when the reservation date and full booking duration have passed.

check the current date and time from the database or server whenever the table availability page is opened.

if a booking time has finished, automatically update its booking status to completed and release the reserved table.

show the released table with a green available indicator so another customer can book it.

do not keep old or expired bookings marked as booked.

check table availability according to the selected booking date and time, not only the current table status.

allow customers to book the same table again for a new available time slot.

run the availability check on the backend before displaying tables and again before confirming a new reservation.

use pakistan standard time (asia/karachi) consistently for all booking dates and times.

make sure expired reservations become available automatically without requiring an admin to manually change the table status.

automatically calculate the reservation end time using the restaurant's configured booking duration. mark a booking as completed only after its full reservation duration has passed, not immediately when its starting time passes.

final booking confirmation

after successful booking, display a beautiful confirmation message:

(thank you for booking! your table has been reserved successfully.)

show the booking number, customer name, phone number, selected table, seating capacity, booking date, and booking time.

add a button (print booking confirmation) so customers can print their booking details.

make sure all database tables work correctly together using proper primary keys, foreign keys, and indexes.

make sure the same design, colours, fonts, and booking functionality work on both localhost and the live website. check all image paths, css links, and page navigation.

keep the complete booking section simple, professional, attractive, secure, and fully responsive.
 
