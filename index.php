<?php
//know if env is being read or not
if (getenv('APP_ENV') === false) {
echo('Warning: .env file not found or not readable. Using system environment variables.');
}
else {
    echo('Info: .env file loaded successfully.');
}
?>