const express = require('express');
const jwt = require('jsonwebtoken');
const fs = require('fs');
const path = require('path');
const cors = require('cors');

const app = express();
app.use(express.json());
app.use(cors());

// Manejo de JSON malformado en el cuerpo de la petición
app.use((err, req, res, next) => {
    if (err instanceof SyntaxError && err.status === 400 && 'body' in err) {
        return res.status(400).json({
            success: false,
            status: 400,
            error: 'Bad Request',
            message: 'El cuerpo JSON de la petición es inválido'
        });
    }
    next(err);
});

const SECRET_KEY = process.env.JWT_SECRET || 'mi_clave_secreta_ultrasegura_node';
const DATA_FILE = path.join(__dirname, 'data.json');

const leerDatos = () => {
    if (!fs.existsSync(DATA_FILE)) return [];
    const data = fs.readFileSync(DATA_FILE, 'utf-8');
    return data.trim() ? JSON.parse(data) : [];
};

const escribirDatos = (data) => {
    fs.writeFileSync(DATA_FILE, JSON.stringify(data, null, 2), 'utf-8');
};

// LOGIN -> Genera el Token JWT
app.post('/api/login', (req, res) => {
    const { username, password } = req.body || {};

    if (username === 'admin' && password === '123456') {
        const payload = { userId: 1, username: 'admin', role: 'administrador' };
        const token = jwt.sign(payload, SECRET_KEY, { expiresIn: '1h' });

        return res.status(200).json({
            success: true,
            status: 200,
            message: 'Autenticación exitosa. Token generado.',
            token
        });
    }

    return res.status(401).json({
        success: false,
        status: 401,
        error: 'Unauthorized',
        message: 'Credenciales inválidas. Usa username: admin / password: 123456'
    });
});

// Middleware de verificación de Token
const verificarToken = (req, res, next) => {
    const authHeader = req.headers['authorization'];
    if (!authHeader) {
        return res.status(401).json({
            success: false,
            status: 401,
            error: 'Unauthorized',
            message: 'Cabecera de autorización (Authorization) faltante'
        });
    }

    const parts = authHeader.split(' ');
    if (parts.length !== 2 || parts[0] !== 'Bearer' || !parts[1]) {
        return res.status(401).json({
            success: false,
            status: 401,
            error: 'Unauthorized',
            message: 'Formato de token inválido. Use: Bearer <token>'
        });
    }

    const token = parts[1];
    jwt.verify(token, SECRET_KEY, (err, decoded) => {
        if (err) {
            return res.status(401).json({
                success: false,
                status: 401,
                error: 'Unauthorized',
                message: 'Token inválido o expirado',
                detalle: err.message
            });
        }
        req.user = decoded;
        next();
    });
};

// CRUD SOBRE JSON
app.get('/api/tareas', verificarToken, (req, res) => {
    const tareas = leerDatos();
    res.status(200).json({
        success: true,
        status: 200,
        mensaje: `Acceso concedido para usuario: ${req.user.username}`,
        total: tareas.length,
        data: tareas
    });
});

app.get('/api/health', (req, res) => {
    res.status(200).json({
        success: true,
        status: 200,
        message: 'API Node.js funcionando correctamente'
    });
});

app.use((req, res) => {
    res.status(404).json({
        success: false,
        status: 404,
        error: 'Not Found',
        message: 'Ruta no encontrada'
    });
});

const PORT = process.env.PORT || 3000;
app.listen(PORT, () => console.log(`Servidor Node.js corriendo en http://localhost:${PORT}`));
