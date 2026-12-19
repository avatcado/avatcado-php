# Security policy

Report vulnerabilities privately to [hello@avatcado.com](mailto:hello@avatcado.com) with “PHP SDK security” in the subject. Include the affected SDK and PHP versions, impact and a minimal reproduction with synthetic data. Keep security reports out of public issues until a fix is available.

Keep API keys and webhook signing secrets on the server. Revoke exposed keys promptly. If a webhook secret was exposed, disable the receiver until you have replaced the secret and updated verification. Redact URLs, request bodies, webhook headers, response data and customer identifiers before sharing diagnostic material. Treat debug traces from custom HTTP clients as sensitive.

Use a supported PHP runtime with current security updates and the latest compatible PHP SDK release.

Set `zend.exception_ignore_args=On` in production. PHP can capture unannotated application and framework arguments in raw exception traces. The client redacts its exception string and debug output. Configure error reporting to exclude raw traces, request data and local variables.
