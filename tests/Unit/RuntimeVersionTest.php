<?php

test('the unit test suite runs', function () {
    expect(PHP_VERSION_ID)->toBeGreaterThanOrEqual(80400);
});
