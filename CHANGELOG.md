# Changelog

## 3.0.1

- Change the default value of the `onetomany_rich.doctrine.timezone` option from `null` to `'UTC'`. Set it to `null` to keep the timezone PostgreSQL is configured with:

    ```yaml
    onetomany_rich:
        doctrine:
            timezone: null
    ```

- Only set the timezone on PostgreSQL connections
- Add a PHPStan extension so the `$lockFactory` property of classes that use `LockTrait` is not reported as never read
