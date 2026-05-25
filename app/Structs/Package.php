<?php

namespace App\Structs;

/**
 * 数据包基类
 *
 * @property int $v 数据包版本
 */
class Package
{
    public string $action = '';

    public function __construct(string $action = '')
    {
        $this->action = $action;
    }

    protected array $_package = [
        'v' => 1,
    ];

    public function __get(string $name)
    {
        if (property_exists($this, $name)) {
            return $this->$name;
        } else {
            return $this->_package[$name] ?? null;
        }
    }

    public function __set(string $name, mixed $value)
    {
        if (property_exists($this, $name)) {
            $this->$name = $value;
        } else {
            $this->_package[$name] = $value;
        }
    }

    /**
     * 获取数据包
     */
    public function getPackage(): array
    {
        return $this->_package;
    }

    /**
     * 设置数据包
     *
     * @param  array  $data  数据
     */
    public function setPackage($data): void
    {
        if (is_array($data)) {
            foreach ($data as $k => $v) {
                if (property_exists($this, $k)) {
                    if (is_array($this->$k) && is_array($v)) {
                        $this->$k = $v + $this->$k;
                    } else {
                        $this->$k = $v;
                    }
                } else {
                    $this->_package[$k] = $v;
                }
            }
        }
    }

    /**
     * 初始化数据包
     *
     * @param  array  $data  数据
     * @return static
     */
    public static function InitPackage(array $data): Package
    {
        $class = get_called_class();
        $object = new $class;
        $object->setPackage($data);

        return $object;
    }
}
