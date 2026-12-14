\getenv relay_database POSTGRES_DB
\getenv relay_password RELAY_APP_PASSWORD

CREATE ROLE food_relay_app LOGIN PASSWORD :'relay_password';
ALTER DATABASE :"relay_database" OWNER TO food_relay_app;
