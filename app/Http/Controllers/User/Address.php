<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\UserAddress;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class Address extends Controller
{
    /**
     * 获取收货地址列表
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user('web');
        $addresses = UserAddress::where('user_id', $user->id)
            ->orderBy('is_default', 'desc')
            ->orderBy('id', 'desc')
            ->get()
            ->map(function ($address) {
                return [
                    'id' => $address->id,
                    'receiver' => $address->receiver,
                    'phone' => $address->phone,
                    'province_code' => $address->province_code,
                    'province' => $address->province,
                    'city_code' => $address->city_code,
                    'city' => $address->city,
                    'area_code' => $address->area_code,
                    'area' => $address->area,
                    'town_code' => $address->town_code,
                    'town' => $address->town,
                    'detail_address' => $address->detail_address,
                    'remark' => $address->remark,
                    'is_default' => $address->is_default,
                    'full_address' => $this->getFullAddress($address),
                ];
            });

        return $this->Success($addresses);
    }

    /**
     * 获取收货地址详情
     */
    public function show(Request $request, UserAddress $address): JsonResponse
    {
        $user = $request->user('web');
        if ($address->user_id != $user->id) return $this->Error('地址不存在');

        return $this->Success([
            'id' => $address->id,
            'receiver' => $address->receiver,
            'phone' => $address->phone,
            'province_code' => $address->province_code,
            'province' => $address->province,
            'city_code' => $address->city_code,
            'city' => $address->city,
            'area_code' => $address->area_code,
            'area' => $address->area,
            'town_code' => $address->town_code,
            'town' => $address->town,
            'detail_address' => $address->detail_address,
            'remark' => $address->remark,
            'is_default' => $address->is_default,
        ]);
    }

    /**
     * 新增收货地址
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user('web');
        $id = $request->input('id');

        try {
            $validated = $request->validate([
                'receiver' => 'required|string|max:50',
                'phone' => 'required|regex:/^1[3-9]\d{9}$/',
                'province_code' => 'required|string|max:20',
                'province' => 'required|string|max:63',
                'city_code' => 'required|string|max:20',
                'city' => 'required|string|max:63',
                'area_code' => 'required|string|max:20',
                'area' => 'required|string|max:63',
                'town_code' => 'required|string|max:20',
                'town' => 'required|string|max:63',
                'detail_address' => 'required|string|max:255',
                'remark' => 'nullable|string|max:255',
                'is_default' => 'boolean',
            ], [
                'receiver.required' => '请输入收件人姓名',
                'phone.required' => '请输入手机号',
                'phone.regex' => '手机号格式不正确',
                'province_code.required' => '请选择省份',
                'province.required' => '请选择省份',
                'city_code.required' => '请选择城市',
                'city.required' => '请选择城市',
                'area_code.required' => '请选择区县',
                'area.required' => '请选择区县',
                'town_code.required' => '请选择乡镇/街道',
                'town.required' => '请选择乡镇/街道',
                'detail_address.required' => '请输入详细地址',
            ]);

            if (empty($id)) {
                $address = new UserAddress();
                $address->user_id = $user->id;
            } else {
                $address = UserAddress::find($id);
                if ($address->user_id != $user->id) return $this->Error('地址不存在');
            }

            // 如果设置为默认地址，先将其他地址取消默认
            if (!empty($validated['is_default'])) {
                UserAddress::where('user_id', $user->id)->update(['is_default' => false]);
            }

            $address->receiver = $validated['receiver'];
            $address->phone = $validated['phone'];
            $address->province_code = $validated['province_code'];
            $address->province = $validated['province'];
            $address->city_code = $validated['city_code'];
            $address->city = $validated['city'];
            $address->area_code = $validated['area_code'];
            $address->area = $validated['area'];
            $address->town_code = $validated['town_code'];
            $address->town = $validated['town'];
            $address->detail_address = $validated['detail_address'];
            $address->remark = $validated['remark'] ?? null;
            $address->is_default = $validated['is_default'] ?? false;
            $address->save();

            return $this->Success([
                'id' => $address->id,
            ], '保存成功');
        } catch (\Illuminate\Validation\ValidationException $e) {
            return $this->Error($e->validator->errors()->first());
        } catch (\Exception $e) {
            return $this->Error($e->getMessage());
        }
    }

    public function action(Request $request, UserAddress $address): JsonResponse
    {
        $action = $request->input('action');
        $user = $request->user('web');
        if ($address->user_id != $user->id) return $this->Error('地址不存在');

        if ($action == 'delete') {
            $address->delete();
            return $this->Success(null, '删除成功');
        } elseif ($action == 'setDefault') {
            // 先将所有地址取消默认
            UserAddress::where('user_id', $user->id)->update(['is_default' => false]);
            // 设置当前地址为默认
            $address->is_default = true;
            $address->save();
            return $this->Success(null, '修改成功');
        } else {
            return $this->Error('未知操作');
        }


    }

    /**
     * 获取完整地址字符串
     */
    private function getFullAddress(UserAddress $address): string
    {
        // 这里可以根据编码查询实际地址名称，暂时返回编码
        // 实际项目中需要对接行政区划数据
        return sprintf(
            '%s %s %s %s %s',
            $address->province,
            $address->city,
            $address->area,
            $address->town,
            $address->detail_address
        );
    }
}
