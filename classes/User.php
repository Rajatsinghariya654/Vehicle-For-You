<?php
// User model — handles DB operations for the users table

class User
{
    private $id;
    private $name;
    private $email;
    private $phone;
    private $city;
    private $profilePic;
    private $createdAt;

    public function __construct(array $row)
    {
        $this->id         = $row['id'];
        $this->name       = $row['name'];
        $this->email      = $row['email'];
        $this->phone      = $row['phone']       ?? '';
        $this->city       = $row['city']        ?? '';
        $this->profilePic = $row['profile_pic'] ?? null;
        $this->createdAt  = $row['created_at']  ?? '';
    }

    public function getId()         { return $this->id; }
    public function getName()       { return $this->name; }
    public function getEmail()      { return $this->email; }
    public function getPhone()      { return $this->phone; }
    public function getCity()       { return $this->city; }
    public function getProfilePic() { return $this->profilePic; }
    public function getCreatedAt()  { return $this->createdAt; }

    // ---- Static DB helpers ----

    public static function findByEmail(PDO $pdo, string $email): ?array
    {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = :email LIMIT 1");
        $stmt->execute(['email' => $email]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function findById(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE id = :id LIMIT 1");
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function create(PDO $pdo, string $name, string $email, string $phone, string $city, string $password): int
    {
        $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
        $stmt = $pdo->prepare(
            "INSERT INTO users (name, email, phone, city, password_hash) VALUES (:name, :email, :phone, :city, :hash)"
        );
        $stmt->execute([
            'name'  => $name,
            'email' => $email,
            'phone' => $phone,
            'city'  => $city,
            'hash'  => $hash,
        ]);
        return (int) $pdo->lastInsertId();
    }

    public static function verifyPassword(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }
}
