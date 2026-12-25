# Blood: what the resolver relies on

Source: official docs and library source at tag `v0.0.22` (`blood guide language`, `ownership`, `effects`, `testing`, `traps`, `packages`, `std`, and `std/json.blood`). Pre-alpha: recheck this list before changing the pinned version.

## Syntax

- Each file starts with `namespace a.b`. There are no imports: other code is reached by its full dotted path.
- `let x = ...` is always mutable. There is no `let mut`.
- Parameters are read-only borrows. `mut x: T` can write, `move x: T` takes ownership, and the call site repeats the word.
- `@derive(Copy)` types copy freely. Everything else moves, or is copied with `.clone()`.
- `fn f(x: T) -> U needs { Service } fails { Error }`. `fail` raises, `?` passes a failure on, `??` gives a default, `try { } catch { }` handles it.
- `match` must cover every case. `if x is .Some(v)` and `let .Some(v) = x else { return }` cover the short cases.
- `for i in 0..n`, `for x in xs`, `while`. Integer overflow and out-of-range indexes stop the program instead of wrapping.
- Closures are written inline, such as `xs.any { x => x > 3 }`.
- `test "name" { assert a == b }`.

## Standard library

- `Vec`: `[]`, `push`, `len`, `contains`, `any`, `find_index`, `sort_by`, `retain`, `Vec.filled`.
- `Map`: `insert`, `remove`, `contains`, `get_view`, `lookup`, `keys_view`. A map keeps insertion order until something is removed.
- `Option`: `.Some`, `.None`, `is_some`.
- `std.slice.any`, because slices have no `contains`.
- `std.json`: `@derive(std.Json)`, `encode`, `decode`. Unknown keys are skipped, missing `Option` fields become `.None`, and other missing fields fail unless they have a default. `@std.Json(rename: "...")` and `rename_all` set the names used in JSON.
- `std.sys.Stdio`: `read_in`, `write_out`, `eprintln`. This is the only system service available in a WASI build.

## Tools

- `toolchain: "0.0.22"` in `package.blood` pins the compiler.
- `blood check`, `blood test`, `blood lint`, `blood build resolver.main -o FILE [--target wasm32-wasi]`.
- Clang 16+ and `wasm-ld` must be installed.
