<?php

namespace App\Models;

use App\Models\Concerns\KeepsEveryChange;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** A type of monthly bill, such as Salaries or Rent. The accountant adds one when it is missing. */
class ExpenseType extends Model
{
    use KeepsEveryChange;

    protected $fillable = ['name', 'created_by'];

    /** The type that means the same: "Salary" finds Salaries, "phone bills" finds Phone Bill. */
    public static function like(?string $name): ?self
    {
        $key = self::key((string) $name);

        return $key === '' ? null : self::query()->orderBy('id')->get()->first(fn (self $type): bool => self::key($type->name) === $key);
    }

    /** Also one that is only a spelling mistake away, so that the list does not get the same type twice. */
    public static function near(string $name): ?self
    {
        $key = self::key($name);

        return self::like($name) ?? self::query()->orderBy('id')->get()
            ->first(fn (self $type): bool => min(strlen($key), strlen(self::key($type->name))) >= 5 && levenshtein($key, self::key($type->name)) <= 1);
    }

    /** A new type, unless the list has it already under nearly the same name. */
    public static function add(string $name, User $user): self
    {
        $name = Str::ucfirst(Str::squish($name));

        if (self::key($name) === '') {
            throw ValidationException::withMessages(['new_type' => 'Write what kind of bill it is, such as Water Bill.']);
        }
        if ($near = self::near($name)) {
            throw ValidationException::withMessages(['new_type' => "\"{$near->name}\" is already in the list. Choose it there."]);
        }

        return self::create(['name' => $name, 'created_by' => $user->id]);
    }

    /** What is left of a name without "bill" and the like, in the singular. */
    public static function key(string $name): string
    {
        return Str::of($name)->ascii()->lower()->replaceMatches('/[^a-z0-9]+/', ' ')->trim()->explode(' ')
            ->reject(fn (string $word): bool => in_array($word, ['', 'bill', 'bills', 'expense', 'expenses', 'charge', 'charges', 'payment', 'payments', 'monthly'], true))
            ->map(fn (string $word): string => preg_replace(['/ies$/', '/([^su])s$/'], ['y', '$1'], $word))->implode('');
    }
}
