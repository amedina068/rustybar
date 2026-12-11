# The recording proxy of the compat suite (harness/proxy.py). The brotli
# module is the only dependency. The br mode uses it.
FROM python:3.13.18-slim-trixie

RUN pip install --no-cache-dir brotli==1.2.1

COPY harness/proxy.py /app/harness/proxy.py

EXPOSE 8080
CMD ["python3", "-u", "/app/harness/proxy.py"]
