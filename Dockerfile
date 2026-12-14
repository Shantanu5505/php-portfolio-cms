FROM php:8.3-apache

# Install MySQL PDO driver, Poppler pdftotext, and Python Pillow + NumPy for BG removal & signature vectorization
RUN apt-get update && apt-get install -y --no-install-recommends \
    poppler-utils \
    python3 \
    python3-pip \
    python3-pil \
    python3-numpy \
    && docker-php-ext-install pdo pdo_mysql \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html
COPY . /var/www/html/

RUN mkdir -p /var/www/html/uploads/profile \
    /var/www/html/uploads/projects \
    /var/www/html/uploads/skills \
    /var/www/html/uploads/experience \
    /var/www/html/uploads/certificates \
    /var/www/html/uploads/resume \
    /var/www/html/uploads/branding \
    && chown -R www-data:www-data /var/www/html/uploads \
    && chmod +x /var/www/html/docker-entrypoint.sh

EXPOSE 80
ENTRYPOINT ["/var/www/html/docker-entrypoint.sh"]
