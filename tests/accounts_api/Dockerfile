FROM php:8.3-cli
RUN docker-php-ext-install mysqli
WORKDIR /web
COPY settings/database.php buwanaconn_env.php
COPY settings/accounts_api.php accounts_api_env.php
COPY settings/gobrik.php gobrikconn_env.php
COPY settings/session.php test_session.php
ENV PHP_CLI_SERVER_WORKERS=6
CMD ["php", "-S", "0.0.0.0:8000", "-t", "/web"]
